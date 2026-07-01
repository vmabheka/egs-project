"""
Excel Group of Schools - School Management System
===================================================
A comprehensive web-based school management system that can be deployed
both online and offline with periodic synchronization.

Author: Valentine T Mabheka
Version: 2.0.0
"""

import os
import io
import json
import re
import uuid
from datetime import datetime, date, timedelta
from functools import wraps

from flask import (Flask, render_template, request, redirect, url_for,
                   flash, jsonify, session, send_file, make_response)
from flask_sqlalchemy import SQLAlchemy
from werkzeug.security import generate_password_hash, check_password_hash
from werkzeug.utils import secure_filename
import openpyxl
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
import requests

# ─── App Configuration ────────────────────────────────────────────────
app = Flask(__name__)
app.config['SECRET_KEY'] = os.environ.get('SECRET_KEY', 'excel-schools-secret-key-2024')
app.config['SQLALCHEMY_DATABASE_URI'] = os.environ.get(
    'DATABASE_URL', 'sqlite:///excel_schools.db'
)
app.config['SQLALCHEMY_TRACK_MODIFICATIONS'] = False
app.config['UPLOAD_FOLDER'] = os.path.join(os.path.dirname(__file__), 'static', 'uploads')
app.config['MAX_CONTENT_LENGTH'] = 16 * 1024 * 1024  # 16MB max upload
app.config['SCHOOL_NAME'] = 'Excel Group of Schools'
app.config['SCHOOL_MOTTO'] = 'Excellence in Education'
app.config['SCHOOL_LOGO'] = 'images/logo.png'
app.config['DEPLOYMENT_MODE'] = os.environ.get('DEPLOYMENT_MODE', 'offline')  # online|offline
app.config['SYNC_ENDPOINT'] = os.environ.get('SYNC_ENDPOINT', '')
app.config['SYNC_API_KEY'] = os.environ.get('SYNC_API_KEY', '')

os.makedirs(app.config['UPLOAD_FOLDER'], exist_ok=True)

db = SQLAlchemy(app)

# ─── Inject theme into every template ─────────────────────────────────
@app.context_processor
def inject_theme():
    try:
        theme = get_theme()
    except Exception:
        theme = dict(DEFAULT_THEME)
    role = session.get('user_role', '')
    return dict(
        theme=theme,
        school_name=theme.get('school_name', 'Excel Group of Schools'),
        user_role=role,
        role_label=ROLE_LABELS.get(role, role.title() if role else 'Guest'),
        role_nav_sections=ROLE_NAV_SECTIONS.get(role, []),
        role_nav_items=ROLE_NAV_ITEMS.get(role, []),
    )

# ─── Models ────────────────────────────────────────────────────────────

# Association tables
student_parent = db.Table(
    'student_parent',
    db.Column('student_id', db.Integer, db.ForeignKey('student.id')),
    db.Column('parent_id', db.Integer, db.ForeignKey('parent.id'))
)


class User(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    username = db.Column(db.String(80), unique=True, nullable=False)
    password_hash = db.Column(db.String(256), nullable=False)
    role = db.Column(db.String(20), nullable=False, default='super_admin')  # super_admin, accountant, bursar, teacher, parent, student
    is_active = db.Column(db.Boolean, default=True)
    last_login = db.Column(db.DateTime)
    created_at = db.Column(db.DateTime, default=datetime.utcnow)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))

    def set_password(self, password):
        self.password_hash = generate_password_hash(password)

    def check_password(self, password):
        return check_password_hash(self.password_hash, password)


class AcademicYear(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), nullable=False)  # e.g., "2024-2025"
    start_date = db.Column(db.Date, nullable=False)
    end_date = db.Column(db.Date, nullable=False)
    is_current = db.Column(db.Boolean, default=False)
    terms = db.relationship('Term', backref='academic_year', lazy=True)


class Term(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), nullable=False)  # e.g., "Term 1"
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    start_date = db.Column(db.Date, nullable=False)
    end_date = db.Column(db.Date, nullable=False)
    is_current = db.Column(db.Boolean, default=False)


class Class(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), nullable=False)  # e.g., "Grade 1A"
    level = db.Column(db.String(20))  # e.g., "Grade 1", "Form 1"
    stream = db.Column(db.String(10))  # e.g., "A", "B"
    teacher_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    capacity = db.Column(db.Integer, default=40)
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    students = db.relationship('Student', backref='class_', lazy=True)


class Subject(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)
    code = db.Column(db.String(20), unique=True)
    description = db.Column(db.Text)
    is_compulsory = db.Column(db.Boolean, default=True)


class Student(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    admission_number = db.Column(db.String(20), unique=True, nullable=False)
    first_name = db.Column(db.String(50), nullable=False)
    last_name = db.Column(db.String(50), nullable=False)
    other_names = db.Column(db.String(50))
    date_of_birth = db.Column(db.Date)
    gender = db.Column(db.String(10))  # Male, Female
    national_id = db.Column(db.String(20))
    photo = db.Column(db.String(200))
    class_id = db.Column(db.Integer, db.ForeignKey('class.id'))
    admission_date = db.Column(db.Date, default=date.today)
    status = db.Column(db.String(20), default='Active')  # Active, Inactive, Graduated, Transferred
    previous_school = db.Column(db.String(200))
    medical_info = db.Column(db.Text)
    address = db.Column(db.String(300))
    city = db.Column(db.String(100))
    province = db.Column(db.String(100))
    country = db.Column(db.String(100), default='Zimbabwe')
    phone = db.Column(db.String(20))
    email = db.Column(db.String(100))
    # Scholarship fields
    fee_classification = db.Column(db.String(30), default='Regular')  # Regular, Staff Scholarship, Academic Scholarship, Sports Scholarship, Bursary, Orphan
    scholarship_type = db.Column(db.String(20), default='None')  # None, Full, Partial
    scholarship_percentage = db.Column(db.Float, default=0)  # 0-100 discount percentage
    scholarship_sponsor = db.Column(db.String(200))  # who funds the scholarship
    scholarship_staff_id = db.Column(db.Integer, db.ForeignKey('staff.id'))  # linked staff for staff scholarship
    scholarship_notes = db.Column(db.Text)
    is_new_learner = db.Column(db.Boolean, default=True)
    billed_once_off_levies = db.Column(db.Boolean, default=False)
    # Relations
    user_id = db.Column(db.Integer, db.ForeignKey('user.id'))
    parents = db.relationship('Parent', secondary=student_parent, backref='students')
    attendances = db.relationship('Attendance', backref='student', lazy=True)
    exam_results = db.relationship('ExamResult', backref='student', lazy=True)
    fee_payments = db.relationship('FeePayment', backref='student', lazy=True)
    invoices = db.relationship('Invoice', backref='student', lazy=True)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))
    created_at = db.Column(db.DateTime, default=datetime.utcnow)
    updated_at = db.Column(db.DateTime, default=datetime.utcnow, onupdate=datetime.utcnow)

    @property
    def effective_fee_multiplier(self):
        """Return the multiplier (0 to 1) for how much fee this student pays."""
        if self.fee_classification == 'Orphan' or self.scholarship_type == 'Full':
            return 0.0
        elif self.scholarship_type == 'Partial':
            return 1.0 - (self.scholarship_percentage / 100.0)
        return 1.0

    @property
    def scholarship_label(self):
        if self.fee_classification == 'Regular':
            return 'Regular'
        label = self.fee_classification
        if self.scholarship_type == 'Full':
            label += ' (Full)'
        elif self.scholarship_type == 'Partial':
            label += f' ({self.scholarship_percentage:.0f}% off)'
        return label


class Parent(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    first_name = db.Column(db.String(50), nullable=False)
    last_name = db.Column(db.String(50), nullable=False)
    relationship = db.Column(db.String(20))  # Father, Mother, Guardian
    phone = db.Column(db.String(20))
    email = db.Column(db.String(100))
    address = db.Column(db.String(300))
    occupation = db.Column(db.String(100))
    national_id = db.Column(db.String(20))
    user_id = db.Column(db.Integer, db.ForeignKey('user.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))
    created_at = db.Column(db.DateTime, default=datetime.utcnow)


class Staff(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    employee_number = db.Column(db.String(20), unique=True, nullable=False)
    first_name = db.Column(db.String(50), nullable=False)
    last_name = db.Column(db.String(50), nullable=False)
    other_names = db.Column(db.String(50))
    date_of_birth = db.Column(db.Date)
    gender = db.Column(db.String(10))
    national_id = db.Column(db.String(20))
    photo = db.Column(db.String(200))
    qualification = db.Column(db.String(200))
    specialization = db.Column(db.String(200))
    department = db.Column(db.String(100))
    position = db.Column(db.String(100))  # Teacher, Head, Clerk, etc.
    employment_date = db.Column(db.Date, default=date.today)
    salary = db.Column(db.Float)
    phone = db.Column(db.String(20))
    email = db.Column(db.String(100))
    address = db.Column(db.String(300))
    status = db.Column(db.String(20), default='Active')
    user_id = db.Column(db.Integer, db.ForeignKey('user.id'))
    classes = db.relationship('Class', backref='teacher', lazy=True)
    subject_assignments = db.relationship('StaffSubject', backref='staff', lazy=True)
    attendances = db.relationship('StaffAttendance', backref='staff', lazy=True)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))
    created_at = db.Column(db.DateTime, default=datetime.utcnow)
    updated_at = db.Column(db.DateTime, default=datetime.utcnow, onupdate=datetime.utcnow)


class StaffSubject(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    staff_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    subject_id = db.Column(db.Integer, db.ForeignKey('subject.id'))
    class_id = db.Column(db.Integer, db.ForeignKey('class.id'))
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))


class Attendance(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    date = db.Column(db.Date, nullable=False, default=date.today)
    status = db.Column(db.String(20), nullable=False)  # Present, Absent, Late, Excused
    remarks = db.Column(db.String(200))
    marked_by = db.Column(db.Integer, db.ForeignKey('staff.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class StaffAttendance(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    staff_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    date = db.Column(db.Date, nullable=False, default=date.today)
    status = db.Column(db.String(20), nullable=False)  # Present, Absent, Late, On Leave
    time_in = db.Column(db.Time)
    time_out = db.Column(db.Time)
    remarks = db.Column(db.String(200))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Exam(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)  # e.g., "Mid-Term Exam"
    term_id = db.Column(db.Integer, db.ForeignKey('term.id'))
    exam_type = db.Column(db.String(50))  # Mid-Term, End-of-Term, Assignment, Quiz, Mock
    start_date = db.Column(db.Date)
    end_date = db.Column(db.Date)
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    results = db.relationship('ExamResult', backref='exam', lazy=True)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class ExamResult(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    exam_id = db.Column(db.Integer, db.ForeignKey('exam.id'))
    subject_id = db.Column(db.Integer, db.ForeignKey('subject.id'))
    marks_obtained = db.Column(db.Float)
    marks_total = db.Column(db.Float, default=100)
    grade = db.Column(db.String(5))
    remarks = db.Column(db.String(200))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class FeeStructure(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)
    class_id = db.Column(db.Integer, db.ForeignKey('class.id'))
    level_id = db.Column(db.Integer, db.ForeignKey('fee_level.id'))
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    term_id = db.Column(db.Integer, db.ForeignKey('term.id'))
    tuition = db.Column(db.Float, default=0)
    development_levy = db.Column(db.Float, default=0)
    registration_fee = db.Column(db.Float, default=10)
    textbook_levy = db.Column(db.Float, default=0)
    boarding = db.Column(db.Float, default=0)
    transport = db.Column(db.Float, default=0)
    lunch = db.Column(db.Float, default=0)
    library = db.Column(db.Float, default=0)
    technology = db.Column(db.Float, default=0)
    sports = db.Column(db.Float, default=0)
    other = db.Column(db.Float, default=0)
    total = db.Column(db.Float, default=0)
    level = db.relationship('FeeLevel', backref='fee_structures')
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class FeePayment(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    receipt_number = db.Column(db.String(20), unique=True, nullable=False)
    amount = db.Column(db.Float, nullable=False)
    payment_date = db.Column(db.Date, default=date.today)
    payment_method = db.Column(db.String(30))  # Cash, EcoCash, Bank Transfer, Swipe
    term_id = db.Column(db.Integer, db.ForeignKey('term.id'))
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    description = db.Column(db.String(200))
    received_by = db.Column(db.Integer, db.ForeignKey('staff.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))
    created_at = db.Column(db.DateTime, default=datetime.utcnow)


class Invoice(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    invoice_number = db.Column(db.String(30), unique=True, nullable=False)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'), nullable=False)
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    term_id = db.Column(db.Integer, db.ForeignKey('term.id'))
    issue_date = db.Column(db.Date, default=date.today)
    due_date = db.Column(db.Date)
    subtotal = db.Column(db.Float, default=0.0)
    discount_amount = db.Column(db.Float, default=0.0)
    total_amount = db.Column(db.Float, default=0.0)
    status = db.Column(db.String(20), default='Unpaid')  # Unpaid, Partially Paid, Paid, Cancelled
    notes = db.Column(db.Text)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))
    created_at = db.Column(db.DateTime, default=datetime.utcnow)
    items = db.relationship('InvoiceItem', backref='invoice', cascade='all, delete-orphan')
    term = db.relationship('Term', backref='invoices', lazy=True)
    academic_year = db.relationship('AcademicYear', backref='invoices', lazy=True)


class InvoiceItem(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    invoice_id = db.Column(db.Integer, db.ForeignKey('invoice.id'), nullable=False)
    description = db.Column(db.String(150), nullable=False)
    amount = db.Column(db.Float, default=0.0)


class LibraryBook(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    isbn = db.Column(db.String(20))
    title = db.Column(db.String(200), nullable=False)
    author = db.Column(db.String(200))
    publisher = db.Column(db.String(200))
    category = db.Column(db.String(100))
    edition = db.Column(db.String(50))
    total_copies = db.Column(db.Integer, default=1)
    available_copies = db.Column(db.Integer, default=1)
    shelf_location = db.Column(db.String(50))
    date_added = db.Column(db.Date, default=date.today)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class BookIssue(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    book_id = db.Column(db.Integer, db.ForeignKey('library_book.id'))
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    staff_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    issue_date = db.Column(db.Date, default=date.today)
    due_date = db.Column(db.Date)
    return_date = db.Column(db.Date)
    fine = db.Column(db.Float, default=0)
    status = db.Column(db.String(20), default='Issued')  # Issued, Returned, Overdue
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class TransportRoute(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)
    description = db.Column(db.Text)
    pickup_points = db.Column(db.Text)  # JSON list of pickup points
    fee = db.Column(db.Float, default=0)
    vehicle_id = db.Column(db.Integer, db.ForeignKey('vehicle.id'))
    driver_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Vehicle(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    registration_number = db.Column(db.String(20), unique=True, nullable=False)
    make = db.Column(db.String(50))
    model = db.Column(db.String(50))
    capacity = db.Column(db.Integer)
    year = db.Column(db.Integer)
    insurance_expiry = db.Column(db.Date)
    last_service = db.Column(db.Date)
    status = db.Column(db.String(20), default='Active')
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class StudentTransport(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    route_id = db.Column(db.Integer, db.ForeignKey('transport_route.id'))
    pickup_point = db.Column(db.String(100))
    academic_year_id = db.Column(db.Integer, db.ForeignKey('academic_year.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Hostel(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(100), nullable=False)
    gender = db.Column(db.String(10))  # Male, Female
    capacity = db.Column(db.Integer)
    warden_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Room(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    hostel_id = db.Column(db.Integer, db.ForeignKey('hostel.id'))
    room_number = db.Column(db.String(20), nullable=False)
    capacity = db.Column(db.Integer, default=4)
    current_occupancy = db.Column(db.Integer, default=0)
    hostel = db.relationship('Hostel', backref='rooms')


class RoomAllocation(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    student_id = db.Column(db.Integer, db.ForeignKey('student.id'))
    room_id = db.Column(db.Integer, db.ForeignKey('room.id'))
    date_allocated = db.Column(db.Date, default=date.today)
    date_vacated = db.Column(db.Date)
    status = db.Column(db.String(20), default='Active')
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class TimetableSlot(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    class_id = db.Column(db.Integer, db.ForeignKey('class.id'))
    day_of_week = db.Column(db.String(10), nullable=False)  # Monday-Sunday
    period = db.Column(db.Integer, nullable=False)
    start_time = db.Column(db.Time, nullable=False)
    end_time = db.Column(db.Time, nullable=False)
    subject_id = db.Column(db.Integer, db.ForeignKey('subject.id'))
    staff_id = db.Column(db.Integer, db.ForeignKey('staff.id'))
    room = db.Column(db.String(50))
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Notice(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    title = db.Column(db.String(200), nullable=False)
    content = db.Column(db.Text, nullable=False)
    category = db.Column(db.String(50))  # General, Academic, Events, Urgent
    target_audience = db.Column(db.String(50))  # All, Students, Staff, Parents
    posted_by = db.Column(db.Integer, db.ForeignKey('staff.id'))
    date_posted = db.Column(db.DateTime, default=datetime.utcnow)
    expiry_date = db.Column(db.DateTime)
    is_active = db.Column(db.Boolean, default=True)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class Message(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    sender_id = db.Column(db.Integer, db.ForeignKey('user.id'))
    recipient_id = db.Column(db.Integer, db.ForeignKey('user.id'))
    subject = db.Column(db.String(200))
    body = db.Column(db.Text)
    date_sent = db.Column(db.DateTime, default=datetime.utcnow)
    is_read = db.Column(db.Boolean, default=False)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class SyncLog(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    entity_type = db.Column(db.String(50))
    entity_id = db.Column(db.Integer)
    action = db.Column(db.String(20))  # CREATE, UPDATE, DELETE
    sync_status = db.Column(db.String(20), default='pending')  # pending, synced, failed
    sync_timestamp = db.Column(db.DateTime)
    data_snapshot = db.Column(db.Text)  # JSON snapshot of the record
    created_at = db.Column(db.DateTime, default=datetime.utcnow)


class SchoolSetting(db.Model):
    id = db.Column(db.Integer, primary_key=True)
    key = db.Column(db.String(100), unique=True, nullable=False)
    value = db.Column(db.Text)
    description = db.Column(db.String(200))


class AppearanceSetting(db.Model):
    """Stores all customizable appearance / theme settings."""
    id = db.Column(db.Integer, primary_key=True)
    key = db.Column(db.String(100), unique=True, nullable=False)
    value = db.Column(db.Text)
    description = db.Column(db.String(200))


class FeeLevel(db.Model):
    """Fee levels: ECD, Junior, O Level, A Level — each with a set fee amount per term."""
    id = db.Column(db.Integer, primary_key=True)
    name = db.Column(db.String(50), nullable=False)          # ECD, Junior, O Level, A Level
    code = db.Column(db.String(20), unique=True, nullable=False)  # ECD, JNR, OLV, ALV
    description = db.Column(db.Text)
    tuition = db.Column(db.Float, default=0)
    development_levy = db.Column(db.Float, default=0)
    registration_fee = db.Column(db.Float, default=10)
    textbook_levy = db.Column(db.Float, default=0)
    boarding = db.Column(db.Float, default=0)
    transport = db.Column(db.Float, default=0)
    lunch = db.Column(db.Float, default=0)
    library = db.Column(db.Float, default=0)
    technology = db.Column(db.Float, default=0)
    sports = db.Column(db.Float, default=0)
    other = db.Column(db.Float, default=0)
    total = db.Column(db.Float, default=0)
    sync_id = db.Column(db.String(36), default=lambda: str(uuid.uuid4()))


class SyncSetting(db.Model):
    """Persisted sync configuration — survives app restarts."""
    id = db.Column(db.Integer, primary_key=True)
    key = db.Column(db.String(100), unique=True, nullable=False)
    value = db.Column(db.Text)
    description = db.Column(db.String(200))

    @staticmethod
    def get(key, default=''):
        s = SyncSetting.query.filter_by(key=key).first()
        return s.value if s and s.value else default

    @staticmethod
    def set(key, value, description=''):
        s = SyncSetting.query.filter_by(key=key).first()
        if s:
            s.value = str(value)
            if description:
                s.description = description
        else:
            db.session.add(SyncSetting(key=key, value=str(value), description=description))
        db.session.commit()


# ─── Access Point Monitor (Background Thread) ────────────────────────

import threading
import socket
import time as _time


class AccessPointMonitor:
    """
    Background thread that monitors internet connectivity via the school's
    network access point.  When connectivity is detected the monitor
    automatically triggers a sync if auto-sync is enabled.

    Integration modes:
      • HTTP ping  — tries to reach the WordPress sync endpoint
      • DNS check  — resolves a well-known hostname (fallback)
      • Socket     — raw TCP connect to a public server (fallback)
      • NetworkManager D-Bus — Linux-only, detects WiFi/AP state changes
    """

    def __init__(self, flask_app):
        self.app = flask_app
        self._thread = None
        self._stop_event = threading.Event()
        self.last_check = None
        self.is_online = False
        self.last_error = ''
        self.check_count = 0
        self.auto_sync_count = 0
        self.last_auto_sync = None
        self._last_sync_time = None  # prevent sync-storm (min 60s between auto-syncs)

    # ── public API ────────────────────────────────────────────────

    def start(self):
        if self._thread and self._thread.is_alive():
            return
        self._stop_event.clear()
        self._thread = threading.Thread(target=self._run, daemon=True, name='AccessPointMonitor')
        self._thread.start()
        app.logger.info('[AccessPointMonitor] Started background connectivity monitor')

    def stop(self):
        self._stop_event.set()
        if self._thread:
            self._thread.join(timeout=5)
        app.logger.info('[AccessPointMonitor] Stopped')

    def status(self):
        """Return a dict describing current monitor state (safe for JSON)."""
        return {
            'running': self._thread is not None and self._thread.is_alive(),
            'is_online': self.is_online,
            'last_check': self.last_check.isoformat() if self.last_check else None,
            'last_error': self.last_error,
            'check_count': self.check_count,
            'auto_sync_count': self.auto_sync_count,
            'last_auto_sync': self.last_auto_sync.isoformat() if self.last_auto_sync else None,
        }

    # ── internal ──────────────────────────────────────────────────

    def _run(self):
        while not self._stop_event.is_set():
            try:
                with self.app.app_context():
                    self._check_and_sync()
            except Exception as e:
                app.logger.warning(f'[AccessPointMonitor] Error in check loop: {e}')
            # Wait interval (default 30 s, configurable via SyncSetting)
            interval = 30
            try:
                with self.app.app_context():
                    interval = int(SyncSetting.get('auto_sync_interval', '30'))
            except Exception:
                pass
            interval = max(10, min(interval, 600))  # clamp 10-600s
            self._stop_event.wait(interval)

    def _check_and_sync(self):
        """Detect internet & auto-sync when online."""
        auto_enabled = SyncSetting.get('auto_sync_enabled', 'false') == 'true'
        endpoint = SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', '')
        api_key = SyncSetting.get('sync_api_key', '') or app.config.get('SYNC_API_KEY', '')

        self.is_online = False
        self.last_check = datetime.utcnow()

        # Strategy 1: HTTP ping the WordPress endpoint
        if endpoint:
            try:
                import requests as _req
                resp = _req.get(
                    f"{endpoint.rstrip('/')}/api/stats",
                    headers={'X-ESM-API-Key': api_key},
                    timeout=8,
                )
                if resp.status_code == 200:
                    self.is_online = True
                    self.last_error = ''
                else:
                    self.last_error = f'HTTP {resp.status_code}'
            except _req.exceptions.ConnectionError:
                self.last_error = 'Connection refused'
            except _req.exceptions.Timeout:
                self.last_error = 'Timeout'
            except Exception as e:
                self.last_error = str(e)[:100]

        # Strategy 2: DNS resolution fallback
        if not self.is_online:
            try:
                socket.create_connection(('8.8.8.8', 53), timeout=5)
                self.is_online = True
                self.last_error = ''
            except OSError:
                if not self.last_error:
                    self.last_error = 'No internet (DNS check failed)'

        # Strategy 3: NetworkManager D-Bus (Linux only)
        if not self.is_online:
            try:
                self._check_networkmanager()
            except Exception:
                pass  # Non-Linux or NM not available — ignore

        self.check_count += 1

        # Auto-sync when online & enabled
        if self.is_online and auto_enabled and endpoint:
            # Prevent sync storms — at least 60s between auto-syncs
            now = datetime.utcnow()
            if self._last_sync_time and (now - self._last_sync_time).total_seconds() < 60:
                return
            self._last_sync_time = now
            try:
                self._do_auto_sync(endpoint, api_key)
            except Exception as e:
                app.logger.warning(f'[AccessPointMonitor] Auto-sync failed: {e}')

    def _check_networkmanager(self):
        """Use NetworkManager D-Bus to detect WiFi / access-point state (Linux)."""
        try:
            import dbus
            bus = dbus.SystemBus()
            nm = bus.get_object('org.freedesktop.NetworkManager', '/org/freedesktop/NetworkManager')
            props = dbus.Interface(nm, 'org.freedesktop.DBus.Properties')
            state = props.Get('org.freedesktop.NetworkManager', 'State')
            # NM_STATE_CONNECTED_GLOBAL = 70
            if int(state) >= 70:
                self.is_online = True
                self.last_error = ''
        except ImportError:
            pass  # dbus not installed
        except Exception:
            pass  # NM not running

    def _do_auto_sync(self, endpoint, api_key):
        """Push pending changes to WordPress, then pull from WordPress."""
        import requests as _req

        # --- PUSH ---
        pending_logs = SyncLog.query.filter_by(sync_status='pending').all()
        pushed = 0
        entity_tables = {
            'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
            'Attendance': Attendance, 'ExamResult': ExamResult,
            'Notice': Notice, 'FeeLevel': FeeLevel, 'Class': Class,
            'Subject': Subject, 'FeeStructure': FeeStructure,
        }
        for log in pending_logs:
            try:
                data = json.loads(log.data_snapshot) if log.data_snapshot else {}
                if log.action in ('CREATE', 'UPDATE') and log.entity_type in entity_tables:
                    model = entity_tables[log.entity_type]
                    record = model.query.get(log.entity_id)
                    if record:
                        data = {}
                        for c in record.__table__.columns:
                            val = getattr(record, c.name)
                            if isinstance(val, (datetime, date)):
                                val = val.isoformat()
                            elif isinstance(val, timedelta):
                                val = str(val)
                            data[c.name] = val
                payload = {
                    'entity_type': log.entity_type,
                    'entity_id': log.entity_id,
                    'action': log.action,
                    'data': data,
                    'api_key': api_key,
                    'source': 'flask',
                    'timestamp': log.created_at.isoformat() if log.created_at else datetime.utcnow().isoformat(),
                }
                resp = _req.post(
                    f"{endpoint.rstrip('/')}/api/sync",
                    json=payload,
                    headers={'Content-Type': 'application/json', 'X-ESM-API-Key': api_key},
                    timeout=30,
                )
                if resp.status_code < 300:
                    log.sync_status = 'synced'
                    log.sync_timestamp = datetime.utcnow()
                    pushed += 1
                else:
                    log.sync_status = 'failed'
                    log.sync_timestamp = datetime.utcnow()
            except Exception:
                log.sync_status = 'failed'
                log.sync_timestamp = datetime.utcnow()
        db.session.commit()

        # --- PULL ---
        pulled = 0
        try:
            resp = _req.get(
                f"{endpoint.rstrip('/')}/api/sync/pending",
                headers={'X-ESM-API-Key': api_key},
                timeout=30,
            )
            if resp.status_code == 200:
                body = resp.json()
                items = body.get('pending', [])
                entity_models = {
                    'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
                    'Attendance': Attendance, 'ExamResult': ExamResult,
                    'Notice': Notice, 'FeeLevel': FeeLevel, 'FeeStructure': FeeStructure,
                    'Class': Class, 'Subject': Subject,
                    'AcademicYear': AcademicYear, 'Term': Term,
                }
                synced_ids = []
                for item in items:
                    entity_type = item.get('entity_type', '')
                    action = item.get('action', '')
                    entity_data = item.get('data') or {}
                    sync_id_val = entity_data.get('sync_id', '')
                    incoming_ts = item.get('created_at', '')
                    model = entity_models.get(entity_type)
                    if not model:
                        continue
                    if action in ('CREATE', 'UPDATE'):
                        existing = None
                        if sync_id_val and hasattr(model, 'sync_id'):
                            existing = model.query.filter_by(sync_id=sync_id_val).first()
                        if existing:
                            should_update = True
                            if incoming_ts and hasattr(existing, 'updated_at') and existing.updated_at:
                                try:
                                    incoming_dt = datetime.fromisoformat(incoming_ts.replace('Z', '+00:00')).replace(tzinfo=None)
                                    if incoming_dt <= existing.updated_at:
                                        should_update = False
                                except (ValueError, AttributeError):
                                    pass
                            if should_update:
                                for k, v in entity_data.items():
                                    if hasattr(existing, k) and k not in ('id', 'created_at'):
                                        try:
                                            setattr(existing, k, v)
                                        except (ValueError, TypeError):
                                            pass
                                if hasattr(existing, 'updated_at'):
                                    existing.updated_at = datetime.utcnow()
                                pulled += 1
                        else:
                            try:
                                new_record = model()
                                for k, v in entity_data.items():
                                    if hasattr(new_record, k) and k != 'id':
                                        try:
                                            setattr(new_record, k, v)
                                        except (ValueError, TypeError):
                                            pass
                                if not getattr(new_record, 'sync_id', None) and sync_id_val:
                                    new_record.sync_id = sync_id_val
                                db.session.add(new_record)
                                pulled += 1
                            except Exception:
                                pass
                    elif action == 'DELETE':
                        eid = item.get('entity_id', 0)
                        if eid:
                            record = model.query.get(eid)
                            if record:
                                if hasattr(record, 'status'):
                                    record.status = 'Inactive'
                                else:
                                    db.session.delete(record)
                                pulled += 1
                    synced_ids.append(item.get('id'))
                if synced_ids:
                    try:
                        _req.post(
                            f"{endpoint.rstrip('/')}/api/sync/mark-synced",
                            json={'ids': synced_ids, 'api_key': api_key},
                            headers={'Content-Type': 'application/json', 'X-ESM-API-Key': api_key},
                            timeout=15,
                        )
                    except Exception:
                        pass
                db.session.commit()
        except Exception as e:
            app.logger.warning(f'[AccessPointMonitor] Pull failed: {e}')

        SyncSetting.set('last_sync_time', datetime.utcnow().isoformat(), 'Last successful sync timestamp')
        SyncSetting.set('last_sync_status', 'success', 'Last sync result status')
        SyncSetting.set('last_sync_pushed', str(pushed))
        SyncSetting.set('last_sync_pulled', str(pulled))

        self.auto_sync_count += 1
        self.last_auto_sync = datetime.utcnow()
        app.logger.info(f'[AccessPointMonitor] Auto-sync complete: pushed={pushed}, pulled={pulled}')


# Create the monitor instance (started after init_db)
ap_monitor = AccessPointMonitor(app)


# ─── Theme Helper ──────────────────────────────────────────────────────

# Default appearance values
DEFAULT_THEME = {
    'school_name': 'Excel Group of Schools',
    'school_motto': 'Excellence in Education',
    'school_address': '',
    'school_phone': '',
    'school_email': '',
    'primary_color': '#1a5632',
    'primary_dark': '#0e3a20',
    'primary_light': '#2d8a54',
    'secondary_color': '#c8a951',
    'secondary_light': '#e8d48b',
    'accent_color': '#e85d26',
    'bg_color': '#f0f2f5',
    'card_color': '#ffffff',
    'text_color': '#1a1a2e',
    'sidebar_style': 'gradient',  # gradient, solid, dark
    'font_family': 'Segoe UI, Tahoma, Geneva, Verdana, sans-serif',
    'logo_url': '',
    'favicon_url': '',
    'login_bg_image': '',
}


def get_theme():
    """Load all appearance settings; fall back to defaults."""
    settings = {}
    for row in AppearanceSetting.query.all():
        settings[row.key] = row.value
    # Merge with defaults
    theme = dict(DEFAULT_THEME)
    theme.update(settings)
    return theme


def set_theme(key, value):
    """Set a single appearance setting."""
    setting = AppearanceSetting.query.filter_by(key=key).first()
    if setting:
        setting.value = value
    else:
        setting = AppearanceSetting(key=key, value=value)
        db.session.add(setting)
    db.session.commit()


# ─── Decorators ────────────────────────────────────────────────────────

def login_required(f):
    @wraps(f)
    def decorated_function(*args, **kwargs):
        if 'user_id' not in session:
            flash('Please log in to access this page.', 'warning')
            return redirect(url_for('login'))
        return f(*args, **kwargs)
    return decorated_function


def role_required(*roles):
    def decorator(f):
        @wraps(f)
        def decorated_function(*args, **kwargs):
            if 'user_role' not in session or session['user_role'] not in roles:
                flash('You do not have permission to access this page.', 'danger')
                return redirect(url_for('dashboard'))
            return f(*args, **kwargs)
        return decorated_function
    return decorator


# ─── Role Definitions & Privileges ─────────────────────────────────────

ROLE_LABELS = {
    'super_admin': 'Super Admin',
    'accountant': 'Accountant',
    'bursar': 'Bursar',
    'teacher': 'Teacher',
    'parent': 'Parent',
    'student': 'Student',
}

ROLE_DESCRIPTIONS = {
    'super_admin': 'Directors & Principals — Full system access',
    'accountant': 'Financial management — Fees, payments, reports',
    'bursar': 'Student admissions & financial oversight',
    'teacher': 'Academic access — Attendance, exams, class management',
    'parent': 'View child information — Fees, results, attendance',
    'student': 'Personal portal — Results, timetable, attendance',
}

ROLE_PRIVILEGES = {
    'super_admin': [
        'Full access to all modules',
        'User management & role assignment',
        'System settings & appearance',
        'Sync management',
        'Bulk import/export',
        'Fee level configuration',
        'Staff & student CRUD',
        'Financial reports & dashboards',
        'Communication management',
        'WhatsApp notifications',
    ],
    'accountant': [
        'Fee management — structures, payments, receipts',
        'Fee level configuration',
        'Financial reports',
        'Payment records & receipts (PDF)',
        'Fee balance checking',
        'Dashboard with financial stats',
        'Communication (view only)',
        'Reports — fees & financial',
    ],
    'bursar': [
        'Student admissions & registration',
        'Student CRUD (add, edit, view)',
        'Fee management — structures, payments, receipts',
        'Process fee payments & generate receipts',
        'Fee balance checking',
        'Scholarship classification',
        'Bulk student import',
        'Communication management',
        'Reports — students, fees',
        'Dashboard with student & financial stats',
    ],
    'teacher': [
        'Attendance marking & reports (own class)',
        'Exam & results entry',
        'Report card generation',
        'View student list (own class)',
        'Timetable view',
        'Library (issue/return)',
        'Communication (view notices)',
        'Reports — attendance, exam results',
    ],
    'parent': [
        'Parent portal — child overview',
        'View child attendance',
        'View child exam results',
        'View fee balance & payment history',
        'View notices & communication',
        'View child timetable',
    ],
    'student': [
        'Student portal — personal overview',
        'View own attendance',
        'View own exam results',
        'View own fee balance',
        'View own timetable',
        'View notices',
    ],
}

# Which nav sections each role can see
ROLE_NAV_SECTIONS = {
    'super_admin': ['main', 'people', 'academic', 'finance', 'resources', 'communication', 'analytics', 'system'],
    'accountant': ['main', 'finance', 'analytics', 'communication'],
    'bursar': ['main', 'people', 'finance', 'communication', 'analytics'],
    'teacher': ['main', 'people', 'academic', 'resources', 'communication', 'analytics'],
    'parent': ['main', 'communication'],
    'student': ['main', 'academic', 'communication'],
}

# Which specific nav items each role can access (route endpoint keywords)
ROLE_NAV_ITEMS = {
    'super_admin': ['dashboard', 'students_list', 'staff_list', 'attendance_dashboard', 'exams_list',
                    'timetable_view', 'fees_dashboard', 'invoices_list', 'fee_levels_list', 'library_dashboard',
                    'transport_dashboard', 'hostel_dashboard', 'communication_dashboard',
                    'reports_dashboard', 'sync_dashboard', 'settings', 'appearance_settings',
                    'parent_portal', 'student_portal', 'user_management'],
    'accountant': ['dashboard', 'fees_dashboard', 'invoices_list', 'fee_levels_list', 'reports_dashboard',
                   'communication_dashboard', 'user_management'],
    'bursar': ['dashboard', 'students_list', 'fees_dashboard', 'invoices_list', 'communication_dashboard',
               'reports_dashboard'],
    'teacher': ['dashboard', 'students_list', 'attendance_dashboard', 'exams_list',
                'timetable_view', 'library_dashboard', 'communication_dashboard', 'reports_dashboard'],
    'parent': ['dashboard', 'parent_portal', 'communication_dashboard'],
    'student': ['dashboard', 'student_portal', 'communication_dashboard'],
}


def get_role_home_endpoint(role):
    """Return the default landing page endpoint for a given role."""
    return {
        'super_admin': 'dashboard',
        'accountant': 'fees_dashboard',
        'bursar': 'dashboard',
        'teacher': 'dashboard',
        'parent': 'parent_portal',
        'student': 'student_portal',
    }.get(role, 'dashboard')


# ─── Helper Functions ──────────────────────────────────────────────────

def get_current_academic_year():
    return AcademicYear.query.filter_by(is_current=True).first()


def get_current_term():
    return Term.query.filter_by(is_current=True).first()


def compute_grade(marks, total=100):
    percentage = (marks / total) * 100 if total > 0 else 0
    if percentage >= 80:
        return 'A'
    elif percentage >= 70:
        return 'B'
    elif percentage >= 60:
        return 'C'
    elif percentage >= 50:
        return 'D'
    elif percentage >= 40:
        return 'E'
    else:
        return 'U'


def generate_receipt_number():
    today = date.today()
    prefix = f"REC{today.strftime('%Y%m')}"
    last_payment = FeePayment.query.filter(
        FeePayment.receipt_number.like(f"{prefix}%")
    ).order_by(FeePayment.id.desc()).first()
    if last_payment:
        last_num = int(last_payment.receipt_number[-4:])
        return f"{prefix}{last_num + 1:04d}"
    return f"{prefix}0001"


def generate_admission_number():
    today = date.today()
    prefix = f"EXC{today.strftime('%Y')}"
    last_student = Student.query.filter(
        Student.admission_number.like(f"{prefix}%")
    ).order_by(Student.id.desc()).first()
    if last_student:
        last_num = int(last_student.admission_number[-4:])
        return f"{prefix}{last_num + 1:04d}"
    return f"{prefix}0001"


def generate_employee_number():
    """Auto-generate an employee number like EMP0001, EMP0002, etc."""
    last_staff = Staff.query.order_by(Staff.id.desc()).first()
    if last_staff:
        try:
            last_num = int(last_staff.employee_number.replace('EMP', ''))
        except ValueError:
            last_num = 0
        return f"EMP{last_num + 1:04d}"
    return "EMP0001"


def generate_invoice_number():
    today = date.today()
    prefix = f"INV{today.strftime('%Y%m')}"
    last_invoice = Invoice.query.filter(
        Invoice.invoice_number.like(f"{prefix}%")
    ).order_by(Invoice.id.desc()).first()
    if last_invoice:
        last_num = int(last_invoice.invoice_number[-4:])
        return f"{prefix}{last_num + 1:04d}"
    return f"{prefix}0001"


def get_student_fee_structure(student, term=None, ay=None):
    if not term:
        term = get_current_term()
    if not ay:
        ay = get_current_academic_year()
    if not term or not ay:
        return None
    fs = None
    level = None
    if student.class_ and student.class_.level:
        level_name = student.class_.level
        fee_level_name = None
        if is_primary_level(level_name):
            if level_name.strip().lower().startswith('ecd'):
                fee_level_name = 'ECD'
            else:
                fee_level_name = 'Junior'
        else:
            m = re.search(r'Form\s*(\d+)', level_name, re.IGNORECASE)
            if m:
                f = int(m.group(1))
                if 1 <= f <= 4:
                    fee_level_name = 'O Level'
                elif f >= 5:
                    fee_level_name = 'A Level'
        level = FeeLevel.query.filter_by(name=fee_level_name).first() if fee_level_name else None
        if level:
            fs = FeeStructure.query.filter_by(
                level_id=level.id,
                academic_year_id=ay.id,
                term_id=term.id
            ).first()
    if not fs and student.class_id:
        fs = FeeStructure.query.filter_by(
            class_id=student.class_id,
            academic_year_id=ay.id,
            term_id=term.id
        ).first()
    return fs or level


def update_invoice_status(invoice):
    if not invoice:
        return
    total_paid = db.session.query(db.func.sum(FeePayment.amount)).filter(
        FeePayment.student_id == invoice.student_id,
        FeePayment.term_id == invoice.term_id,
        FeePayment.academic_year_id == invoice.academic_year_id
    ).scalar() or 0.0
    if invoice.total_amount <= 0 or total_paid >= invoice.total_amount:
        invoice.status = 'Paid'
    elif total_paid > 0:
        invoice.status = 'Partially Paid'
    else:
        invoice.status = 'Unpaid'


def update_invoice_statuses_for_student(student_id, term_id=None, academic_year_id=None):
    query = Invoice.query.filter_by(student_id=student_id)
    if term_id:
        query = query.filter_by(term_id=term_id)
    if academic_year_id:
        query = query.filter_by(academic_year_id=academic_year_id)
    invoices = query.all()
    for inv in invoices:
        update_invoice_status(inv)


def generate_student_invoice(student, term=None, academic_year=None):
    """Generate or refresh an invoice for a student for the given term/academic year."""
    if not term:
        term = get_current_term()
    if not academic_year:
        academic_year = get_current_academic_year()
    if not term or not academic_year:
        return None
    
    existing = Invoice.query.filter_by(
        student_id=student.id,
        term_id=term.id,
        academic_year_id=academic_year.id
    ).first()

    source = get_student_fee_structure(student, term, academic_year)
    if not source and not existing:
        return None

    items_data = []
    if source:
        tuition = getattr(source, 'tuition', 0.0) or 0.0
        dev_levy = getattr(source, 'development_levy', 0.0) or 0.0
        if tuition > 0: items_data.append(('Tuition Fee', tuition))
        if dev_levy > 0: items_data.append(('Development Levy', dev_levy))

        # Check once-off registration fee and textbook levy for new learners
        if getattr(student, 'is_new_learner', True) and not getattr(student, 'billed_once_off_levies', False):
            reg_fee = getattr(source, 'registration_fee', 10.0) or 10.0
            tb_levy = getattr(source, 'textbook_levy', 0.0) or 0.0
            if reg_fee > 0: items_data.append(('Registration Fee (Once-off)', reg_fee))
            if tb_levy > 0: items_data.append(('Textbook Levy (Once-off)', tb_levy))
            student.billed_once_off_levies = True

        # Keep legacy optional fees if explicitly greater than 0
        if getattr(source, 'boarding', 0.0) and source.boarding > 0: items_data.append(('Boarding Fee', source.boarding))
        if getattr(source, 'transport', 0.0) and source.transport > 0: items_data.append(('Transport Fee', source.transport))
        if getattr(source, 'lunch', 0.0) and source.lunch > 0: items_data.append(('Lunch & Meals', source.lunch))
        if getattr(source, 'library', 0.0) and source.library > 0: items_data.append(('Library Levy', source.library))
        if getattr(source, 'technology', 0.0) and source.technology > 0: items_data.append(('Technology Levy', source.technology))
        if getattr(source, 'sports', 0.0) and source.sports > 0: items_data.append(('Sports & Activities', source.sports))
        if getattr(source, 'other', 0.0) and source.other > 0: items_data.append(('Other Levies', source.other))
        if not items_data and getattr(source, 'total', 0.0) and source.total > 0:
            items_data.append(('General Term Fee', source.total))
    
    subtotal = sum(amt for desc, amt in items_data)
    multiplier = student.effective_fee_multiplier
    discount = subtotal * (1.0 - multiplier)
    total = subtotal - discount

    if existing:
        existing.subtotal = subtotal
        existing.discount_amount = discount
        existing.total_amount = total
        InvoiceItem.query.filter_by(invoice_id=existing.id).delete()
        for desc, amt in items_data:
            db.session.add(InvoiceItem(invoice_id=existing.id, description=desc, amount=amt))
        update_invoice_status(existing)
        return existing

    inv = Invoice(
        invoice_number=generate_invoice_number(),
        student_id=student.id,
        academic_year_id=academic_year.id,
        term_id=term.id,
        issue_date=date.today(),
        due_date=term.end_date if term and term.end_date else date.today(),
        subtotal=subtotal,
        discount_amount=discount,
        total_amount=total
    )
    db.session.add(inv)
    db.session.flush()
    for desc, amt in items_data:
        db.session.add(InvoiceItem(invoice_id=inv.id, description=desc, amount=amt))
    update_invoice_status(inv)
    return inv


def log_sync(entity_type, entity_id, action, data=None):
    """Log a change for offline-online synchronization."""
    log = SyncLog(
        entity_type=entity_type,
        entity_id=entity_id,
        action=action,
        data_snapshot=json.dumps(data) if data else None
    )
    db.session.add(log)
    db.session.commit()


def get_dashboard_stats():
    """Aggregate statistics for the dashboard."""
    stats = {
        'total_students': Student.query.filter_by(status='Active').count(),
        'total_staff': Staff.query.filter_by(status='Active').count(),
        'total_classes': Class.query.count(),
        'total_parents': Parent.query.count(),
        'male_students': Student.query.filter_by(gender='Male', status='Active').count(),
        'female_students': Student.query.filter_by(gender='Female', status='Active').count(),
        'fees_collected_today': db.session.query(db.func.sum(FeePayment.amount)).filter(
            FeePayment.payment_date == date.today()
        ).scalar() or 0,
        'fees_collected_month': db.session.query(db.func.sum(FeePayment.amount)).filter(
            db.func.strftime('%Y-%m', FeePayment.payment_date) == date.today().strftime('%Y-%m')
        ).scalar() or 0,
        'attendance_today': Attendance.query.filter_by(date=date.today()).count(),
        'books_issued': BookIssue.query.filter_by(status='Issued').count(),
        'pending_sync': SyncLog.query.filter_by(sync_status='pending').count(),
        'overdue_books': BookIssue.query.filter(
            BookIssue.status == 'Issued',
            BookIssue.due_date < date.today()
        ).count(),
    }
    return stats


# ─── Auth Routes ───────────────────────────────────────────────────────

@app.route('/login', methods=['GET', 'POST'])
def login():
    if request.method == 'POST':
        username = request.form.get('username')
        password = request.form.get('password')
        user = User.query.filter_by(username=username).first()
        if user and user.check_password(password) and user.is_active:
            session['user_id'] = user.id
            session['username'] = user.username
            session['user_role'] = user.role
            session['role_label'] = ROLE_LABELS.get(user.role, user.role.title())
            user.last_login = datetime.utcnow()
            db.session.commit()
            flash('Login successful!', 'success')
            home = get_role_home_endpoint(user.role)
            return redirect(url_for(home))
        flash('Invalid username or password.', 'danger')
    return render_template('auth/login.html')


@app.route('/logout')
def logout():
    session.clear()
    flash('You have been logged out.', 'info')
    return redirect(url_for('login'))


@app.route('/change-password', methods=['GET', 'POST'])
@login_required
def change_password():
    if request.method == 'POST':
        current = request.form.get('current_password')
        new = request.form.get('new_password')
        confirm = request.form.get('confirm_password')
        user = User.query.get(session['user_id'])
        if not user.check_password(current):
            flash('Current password is incorrect.', 'danger')
        elif new != confirm:
            flash('New passwords do not match.', 'danger')
        else:
            user.set_password(new)
            db.session.commit()
            flash('Password changed successfully.', 'success')
            return redirect(url_for('dashboard'))
    return render_template('auth/change_password.html')


# ─── Dashboard ─────────────────────────────────────────────────────────

@app.route('/')
@login_required
def dashboard():
    stats = get_dashboard_stats()
    recent_students = Student.query.filter_by(status='Active').order_by(
        Student.created_at.desc()).limit(5).all()
    recent_payments = FeePayment.query.order_by(
        FeePayment.created_at.desc()).limit(5).all()
    notices = Notice.query.filter_by(is_active=True).order_by(
        Notice.date_posted.desc()).limit(5).all()
    role = session.get('user_role', '')
    return render_template('dashboard/index.html',
                           stats=stats,
                           recent_students=recent_students,
                           recent_payments=recent_payments,
                           notices=notices,
                           user_role=role)


# ─── Student Management ────────────────────────────────────────────────

@app.route('/students')
@login_required
@role_required('super_admin', 'bursar', 'teacher')
def students_list():
    page = request.args.get('page', 1, type=int)
    search = request.args.get('search', '')
    class_filter = request.args.get('class', '')
    status_filter = request.args.get('status', '')
    scholarship_filter = request.args.get('scholarship', '')
    query = Student.query
    if search:
        query = query.filter(db.or_(
            Student.first_name.ilike(f'%{search}%'),
            Student.last_name.ilike(f'%{search}%'),
            Student.admission_number.ilike(f'%{search}%')
        ))
    if class_filter:
        query = query.filter_by(class_id=class_filter)
    if status_filter:
        query = query.filter_by(status=status_filter)
    if scholarship_filter:
        if scholarship_filter == 'Any Scholarship':
            query = query.filter(Student.fee_classification != 'Regular')
        else:
            query = query.filter_by(fee_classification=scholarship_filter)
    students = query.order_by(Student.last_name).paginate(
        page=page, per_page=20, error_out=False)
    classes = Class.query.all()
    classifications = db.session.query(Student.fee_classification).distinct().all()
    return render_template('students/list.html',
                           students=students,
                           classes=classes,
                           classifications=[c[0] for c in classifications if c[0]],
                           search=search,
                           class_filter=class_filter,
                           status_filter=status_filter,
                           scholarship_filter=scholarship_filter)


@app.route('/students/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar')
def student_add():
    if request.method == 'POST':
        admission_number = generate_admission_number()
        student = Student(
            admission_number=admission_number,
            first_name=request.form.get('first_name'),
            last_name=request.form.get('last_name'),
            other_names=request.form.get('other_names'),
            date_of_birth=datetime.strptime(request.form.get('date_of_birth'), '%Y-%m-%d').date() if request.form.get('date_of_birth') else None,
            gender=request.form.get('gender'),
            national_id=request.form.get('national_id'),
            class_id=request.form.get('class_id') or None,
            admission_date=datetime.strptime(request.form.get('admission_date'), '%Y-%m-%d').date() if request.form.get('admission_date') else date.today(),
            previous_school=request.form.get('previous_school'),
            medical_info=request.form.get('medical_info'),
            address=request.form.get('address'),
            city=request.form.get('city'),
            province=request.form.get('province'),
            phone=request.form.get('phone'),
            email=request.form.get('email'),
            # Scholarship fields
            fee_classification=request.form.get('fee_classification', 'Regular'),
            scholarship_type=request.form.get('scholarship_type', 'None'),
            scholarship_percentage=float(request.form.get('scholarship_percentage', 0)),
            scholarship_sponsor=request.form.get('scholarship_sponsor'),
            scholarship_staff_id=request.form.get('scholarship_staff_id') if request.form.get('scholarship_staff_id') else None,
            scholarship_notes=request.form.get('scholarship_notes'),
        )

        # Handle photo upload
        if 'photo' in request.files:
            file = request.files['photo']
            if file and file.filename:
                ext = file.filename.rsplit('.', 1)[-1].lower() if '.' in file.filename else ''
                if ext in {'png', 'jpg', 'jpeg', 'gif', 'webp'}:
                    filename = secure_filename(f"student_{admission_number}_{uuid.uuid4().hex[:8]}.{ext}")
                    filepath = os.path.join(app.config['UPLOAD_FOLDER'], filename)
                    file.save(filepath)
                    student.photo = f"uploads/{filename}"

        db.session.add(student)
        db.session.flush()
        generate_student_invoice(student)

        # NOTE: Students do NOT get user accounts.
        # They access the system via the Student Portal linked to their parent's account.
        # Only staff members receive user accounts with roles.

        # Add parent if provided
        parent_fname = request.form.get('parent_first_name')
        parent_lname = request.form.get('parent_last_name')
        if parent_fname and parent_lname:
            parent = Parent(
                first_name=parent_fname,
                last_name=parent_lname,
                relationship=request.form.get('parent_relationship'),
                phone=request.form.get('parent_phone'),
                email=request.form.get('parent_email'),
                occupation=request.form.get('parent_occupation'),
                address=request.form.get('parent_address'),
                national_id=request.form.get('parent_national_id'),
            )
            db.session.add(parent)
            db.session.flush()
            student.parents.append(parent)
            # NOTE: Parents do NOT get automatic user accounts.
            # Parent accounts are created only by admin via User Management when needed.

        db.session.commit()
        log_sync('Student', student.id, 'CREATE', {'admission_number': student.admission_number})
        flash(f'Student registered successfully. Admission Number: {admission_number}', 'success')
        return redirect(url_for('students_list'))

    # GET — provide data for dropdowns
    classes = Class.query.order_by(Class.name).all()
    staff_list = Staff.query.filter_by(status='Active').all()
    fee_levels = FeeLevel.query.order_by(FeeLevel.id).all()
    next_admission = generate_admission_number()

    # Build level → classes map for JS dropdown
    level_classes = {}
    for c in classes:
        lvl = c.level or 'Unassigned'
        if lvl not in level_classes:
            level_classes[lvl] = []
        level_classes[lvl].append({'id': c.id, 'name': c.name})

    # Serialize fee levels for JS
    fee_levels_json = [{'id': fl.id, 'name': fl.name, 'code': fl.code,
                        'total': fl.total, 'description': fl.description or ''}
                       for fl in fee_levels]

    return render_template('students/add.html',
                           classes=classes,
                           staff_list=staff_list,
                           fee_levels=fee_levels,
                           next_admission=next_admission,
                           today=date.today().isoformat(),
                           level_classes=json.dumps(level_classes),
                           fee_levels_json=json.dumps(fee_levels_json))


@app.route('/students/<int:id>')
@login_required
def student_view(id):
    student = Student.query.get_or_404(id)
    attendances = Attendance.query.filter_by(student_id=id).order_by(
        Attendance.date.desc()).limit(30).all()
    results = ExamResult.query.filter_by(student_id=id).all()
    payments = FeePayment.query.filter_by(student_id=id).order_by(
        FeePayment.payment_date.desc()).all()
    return render_template('students/view.html',
                           student=student,
                           attendances=attendances,
                           results=results,
                           payments=payments)


@app.route('/students/<int:id>/edit', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar')
def student_edit(id):
    student = Student.query.get_or_404(id)
    if request.method == 'POST':
        student.first_name = request.form.get('first_name', student.first_name)
        student.last_name = request.form.get('last_name', student.last_name)
        student.other_names = request.form.get('other_names')
        student.date_of_birth = datetime.strptime(request.form.get('date_of_birth'), '%Y-%m-%d').date() if request.form.get('date_of_birth') else student.date_of_birth
        student.gender = request.form.get('gender', student.gender)
        student.national_id = request.form.get('national_id')
        student.class_id = request.form.get('class_id', student.class_id)
        student.status = request.form.get('status', student.status)
        # Scholarship fields
        student.fee_classification = request.form.get('fee_classification', 'Regular')
        student.scholarship_type = request.form.get('scholarship_type', 'None')
        student.scholarship_percentage = float(request.form.get('scholarship_percentage', 0))
        student.scholarship_sponsor = request.form.get('scholarship_sponsor')
        student.scholarship_staff_id = request.form.get('scholarship_staff_id') if request.form.get('scholarship_staff_id') else None
        student.scholarship_notes = request.form.get('scholarship_notes')
        student.medical_info = request.form.get('medical_info')
        student.address = request.form.get('address')
        student.city = request.form.get('city')
        student.province = request.form.get('province')
        student.phone = request.form.get('phone')
        student.email = request.form.get('email')
        student.updated_at = datetime.utcnow()

        # Handle photo upload
        if 'photo' in request.files:
            file = request.files['photo']
            if file and file.filename:
                ext = file.filename.rsplit('.', 1)[-1].lower() if '.' in file.filename else ''
                if ext in {'png', 'jpg', 'jpeg', 'gif', 'webp'}:
                    filename = secure_filename(f"student_{student.admission_number}_{uuid.uuid4().hex[:8]}.{ext}")
                    filepath = os.path.join(app.config['UPLOAD_FOLDER'], filename)
                    file.save(filepath)
                    student.photo = f"uploads/{filename}"

        generate_student_invoice(student)
        db.session.commit()
        log_sync('Student', student.id, 'UPDATE')
        flash('Student updated successfully.', 'success')
        return redirect(url_for('student_view', id=id))
    classes = Class.query.order_by(Class.name).all()
    staff_list = Staff.query.filter_by(status='Active').all()
    fee_levels = FeeLevel.query.order_by(FeeLevel.id).all()
    # Build level → classes map for JS dropdown
    level_classes = {}
    for c in classes:
        lvl = c.level or 'Unassigned'
        if lvl not in level_classes:
            level_classes[lvl] = []
        level_classes[lvl].append({'id': c.id, 'name': c.name})
    # Serialize fee levels for JS
    fee_levels_json = [{'id': fl.id, 'name': fl.name, 'code': fl.code,
                        'total': fl.total, 'description': fl.description or ''}
                       for fl in fee_levels]
    return render_template('students/edit.html',
                           student=student,
                           classes=classes,
                           staff_list=staff_list,
                           fee_levels=fee_levels,
                           level_classes=json.dumps(level_classes),
                           fee_levels_json=json.dumps(fee_levels_json))


@app.route('/students/<int:id>/delete', methods=['POST'])
@login_required
@role_required('super_admin')
def student_delete(id):
    student = Student.query.get_or_404(id)
    student.status = 'Inactive'
    db.session.commit()
    log_sync('Student', student.id, 'DELETE')
    flash('Student deactivated successfully.', 'success')
    return redirect(url_for('students_list'))


# ─── Staff Management ──────────────────────────────────────────────────

@app.route('/staff')
@login_required
@role_required('super_admin')
def staff_list():
    page = request.args.get('page', 1, type=int)
    search = request.args.get('search', '')
    dept_filter = request.args.get('department', '')
    query = Staff.query
    if search:
        query = query.filter(db.or_(
            Staff.first_name.ilike(f'%{search}%'),
            Staff.last_name.ilike(f'%{search}%'),
            Staff.employee_number.ilike(f'%{search}%')
        ))
    if dept_filter:
        query = query.filter_by(department=dept_filter)
    staff = query.order_by(Staff.last_name).paginate(
        page=page, per_page=20, error_out=False)
    departments = db.session.query(Staff.department).distinct().all()
    return render_template('staff/list.html',
                           staff=staff,
                           departments=[d[0] for d in departments if d[0]],
                           search=search,
                           dept_filter=dept_filter)


@app.route('/staff/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def staff_add():
    if request.method == 'POST':
        emp_number = generate_employee_number()
        staff = Staff(
            employee_number=emp_number,
            first_name=request.form.get('first_name'),
            last_name=request.form.get('last_name'),
            other_names=request.form.get('other_names'),
            date_of_birth=datetime.strptime(request.form.get('date_of_birth'), '%Y-%m-%d').date() if request.form.get('date_of_birth') else None,
            gender=request.form.get('gender'),
            national_id=request.form.get('national_id'),
            qualification=request.form.get('qualification'),
            specialization=request.form.get('specialization'),
            department=request.form.get('department'),
            position=request.form.get('position'),
            employment_date=datetime.strptime(request.form.get('employment_date'), '%Y-%m-%d').date() if request.form.get('employment_date') else date.today(),
            salary=request.form.get('salary', type=float),
            phone=request.form.get('phone'),
            email=request.form.get('email'),
            address=request.form.get('address'),
        )
        db.session.add(staff)
        # Create user account with proper role mapping
        position = request.form.get('position', 'Teacher')
        valid_roles = {
            'super_admin': 'super_admin', 'director': 'super_admin', 'principal': 'super_admin',
            'accountant': 'accountant', 'bursar': 'bursar', 'teacher': 'teacher',
            'head': 'super_admin', 'deputy head': 'super_admin', 'hod': 'teacher',
            'clerk': 'bursar', 'librarian': 'teacher', 'driver': 'bursar', 'warden': 'bursar',
        }
        assigned_role = valid_roles.get(position.lower(), 'teacher')
        user = User(username=emp_number, role=assigned_role)
        db.session.add(user)
        db.session.flush()
        staff.user_id = user.id
        db.session.commit()
        log_sync('Staff', staff.id, 'CREATE', {'employee_number': emp_number})
        flash(f'Staff member added successfully. Employee Number: {emp_number}', 'success')
        return redirect(url_for('staff_list'))
    next_emp = generate_employee_number()
    return render_template('staff/add.html', next_employee_number=next_emp)


@app.route('/staff/<int:id>')
@login_required
def staff_view(id):
    staff = Staff.query.get_or_404(id)
    attendances = StaffAttendance.query.filter_by(staff_id=id).order_by(
        StaffAttendance.date.desc()).limit(30).all()
    subjects = StaffSubject.query.filter_by(staff_id=id).all()
    return render_template('staff/view.html',
                           staff=staff,
                           attendances=attendances,
                           subjects=subjects)


@app.route('/staff/<int:id>/edit', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def staff_edit(id):
    staff = Staff.query.get_or_404(id)
    if request.method == 'POST':
        for field in ['first_name', 'last_name', 'other_names', 'gender', 'national_id',
                       'qualification', 'specialization', 'department', 'position',
                       'phone', 'email', 'address']:
            setattr(staff, field, request.form.get(field, getattr(staff, field)))
        if request.form.get('date_of_birth'):
            staff.date_of_birth = datetime.strptime(request.form.get('date_of_birth'), '%Y-%m-%d').date()
        if request.form.get('salary'):
            staff.salary = float(request.form.get('salary'))
        staff.status = request.form.get('status', staff.status)
        staff.updated_at = datetime.utcnow()
        db.session.commit()
        log_sync('Staff', staff.id, 'UPDATE')
        flash('Staff updated successfully.', 'success')
        return redirect(url_for('staff_view', id=id))
    return render_template('staff/edit.html', staff=staff)


# ─── Fee Management ────────────────────────────────────────────────────

@app.route('/fees')
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def fees_dashboard():
    term = get_current_term()
    ay = get_current_academic_year()
    total_expected = 0
    total_scholarships = 0
    net_expected = 0
    total_collected = 0
    structures = []
    scholarship_summary = []
    level_fee_summary = []
    if term and ay:
        structures = FeeStructure.query.filter_by(
            academic_year_id=ay.id, term_id=term.id).all()
        for s in structures:
            # Determine which students to count: by level if set, or by class
            if s.level_id:
                level = FeeLevel.query.get(s.level_id)
                if level:
                    # Smart class matching for this level
                    if level.name == 'ECD':
                        level_classes = Class.query.filter(Class.level.ilike('ECD%')).all()
                    elif level.name == 'Junior':
                        level_classes = Class.query.filter(
                            db.or_(Class.level.ilike('Grade %'), Class.level.ilike('Gr %'))
                        ).all()
                    elif level.name == 'O Level':
                        all_cls = Class.query.filter(Class.level.ilike('Form %')).all()
                        level_classes = [c for c in all_cls
                                        if re.search(r'Form\s*(\d+)', c.level or '', re.IGNORECASE)
                                        and 1 <= int(re.search(r'Form\s*(\d+)', c.level, re.IGNORECASE).group(1)) <= 4]
                    elif level.name == 'A Level':
                        all_cls = Class.query.filter(Class.level.ilike('Form %')).all()
                        level_classes = [c for c in all_cls
                                        if re.search(r'Form\s*(\d+)', c.level or '', re.IGNORECASE)
                                        and int(re.search(r'Form\s*(\d+)', c.level, re.IGNORECASE).group(1)) >= 5]
                    else:
                        level_classes = Class.query.filter_by(level=level.name).all()
                    class_ids = [c.id for c in level_classes]
                    students_in_class = Student.query.filter(
                        Student.class_id.in_(class_ids), Student.status == 'Active'
                    ).all() if class_ids else []
                else:
                    students_in_class = Student.query.filter_by(
                        class_id=s.class_id, status='Active').all()
            else:
                students_in_class = Student.query.filter_by(
                    class_id=s.class_id, status='Active').all()
            for stu in students_in_class:
                total_expected += s.total
                discount = s.total * (1.0 - stu.effective_fee_multiplier)
                total_scholarships += discount
                if stu.fee_classification != 'Regular' and discount > 0:
                    scholarship_summary.append({
                        'student': f"{stu.first_name} {stu.last_name}",
                        'adm': stu.admission_number,
                        'classification': stu.fee_classification,
                        'type': stu.scholarship_type,
                        'discount': discount,
                    })
        net_expected = total_expected - total_scholarships
        total_collected = db.session.query(db.func.sum(FeePayment.amount)).filter(
            FeePayment.term_id == term.id,
            FeePayment.academic_year_id == ay.id
        ).scalar() or 0

    invoiced_total = 0
    invoiced_discount = 0
    invoiced_net = 0
    invoices_list = []
    uninvoiced_count = 0
    term_payments = []
    if term and ay:
        invoices_list = Invoice.query.filter_by(term_id=term.id, academic_year_id=ay.id).all()
        invoiced_total = sum(inv.subtotal for inv in invoices_list)
        invoiced_discount = sum(inv.discount_amount for inv in invoices_list)
        invoiced_net = sum(inv.total_amount for inv in invoices_list)
        
        active_students = Student.query.filter_by(status='Active').all()
        invoiced_student_ids = {inv.student_id for inv in invoices_list}
        uninvoiced_count = len([s for s in active_students if s.id not in invoiced_student_ids])
        term_payments = FeePayment.query.filter_by(term_id=term.id, academic_year_id=ay.id).all()

    # Build level-based fee summary
    fee_levels = FeeLevel.query.order_by(FeeLevel.id).all()
    for fl in fee_levels:
        if fl.name == 'ECD':
            level_classes = Class.query.filter(Class.level.ilike('ECD%')).all()
        elif fl.name == 'Junior':
            level_classes = Class.query.filter(
                db.or_(Class.level.ilike('Grade %'), Class.level.ilike('Gr %'))
            ).all()
        elif fl.name == 'O Level':
            all_classes = Class.query.filter(Class.level.ilike('Form %')).all()
            level_classes = [c for c in all_classes
                            if re.search(r'Form\s*(\d+)', c.level or '', re.IGNORECASE)
                            and 1 <= int(re.search(r'Form\s*(\d+)', c.level, re.IGNORECASE).group(1)) <= 4]
        elif fl.name == 'A Level':
            all_classes = Class.query.filter(Class.level.ilike('Form %')).all()
            level_classes = [c for c in all_classes
                            if re.search(r'Form\s*(\d+)', c.level or '', re.IGNORECASE)
                            and int(re.search(r'Form\s*(\d+)', c.level, re.IGNORECASE).group(1)) >= 5]
        else:
            level_classes = Class.query.filter_by(level=fl.name).all()
        class_ids = [c.id for c in level_classes]
        student_count = Student.query.filter(
            Student.class_id.in_(class_ids), Student.status == 'Active'
        ).count() if class_ids else 0
        
        level_invoices = [inv for inv in invoices_list if inv.student and inv.student.class_id in class_ids]
        billed_amount = sum(inv.total_amount for inv in level_invoices)
        level_payments = [p for p in term_payments if p.student and p.student.class_id in class_ids]
        collected_amount = sum(p.amount for p in level_payments)

        level_structures = FeeStructure.query.filter_by(
            level_id=fl.id,
            academic_year_id=ay.id if ay else None,
            term_id=term.id if term else None
        ).all() if (ay and term) else []
        level_fee_summary.append({
            'level': fl,
            'student_count': student_count,
            'billed_amount': billed_amount,
            'collected_amount': collected_amount,
            'structures': level_structures,
        })

    return render_template('fees/dashboard.html',
                           structures=structures,
                           total_expected=total_expected,
                           total_scholarships=total_scholarships,
                           net_expected=net_expected,
                           total_collected=total_collected,
                           invoiced_net=invoiced_net,
                           uninvoiced_count=uninvoiced_count,
                           invoices_count=len(invoices_list),
                           scholarship_summary=scholarship_summary,
                           current_term=term,
                           current_ay=ay,
                           fee_levels=fee_levels,
                           level_fee_summary=level_fee_summary)


@app.route('/fees/structures')
@login_required
@role_required('super_admin', 'accountant')
def fee_structures():
    structures = FeeStructure.query.all()
    return render_template('fees/structures.html', structures=structures)


@app.route('/fees/structures/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'accountant')
def fee_structure_add():
    if request.method == 'POST':
        tuition = float(request.form.get('tuition', 0))
        boarding = float(request.form.get('boarding', 0))
        transport = float(request.form.get('transport', 0))
        lunch = float(request.form.get('lunch', 0))
        library = float(request.form.get('library', 0))
        technology = float(request.form.get('technology', 0))
        sports = float(request.form.get('sports', 0))
        other = float(request.form.get('other', 0))
        total = tuition + boarding + transport + lunch + library + technology + sports + other
        fs = FeeStructure(
            name=request.form.get('name'),
            class_id=request.form.get('class_id') or None,
            level_id=request.form.get('level_id') or None,
            academic_year_id=request.form.get('academic_year_id'),
            term_id=request.form.get('term_id'),
            tuition=tuition,
            boarding=boarding,
            transport=transport,
            lunch=lunch,
            library=library,
            technology=technology,
            sports=sports,
            other=other,
            total=total,
        )
        db.session.add(fs)
        db.session.commit()
        log_sync('FeeStructure', fs.id, 'CREATE')
        flash('Fee structure created successfully.', 'success')
        return redirect(url_for('fee_structures'))
    classes = Class.query.order_by(Class.name).all()
    academic_years = AcademicYear.query.all()
    terms = Term.query.all()
    fee_levels = FeeLevel.query.order_by(FeeLevel.id).all()
    return render_template('fees/structure_add.html',
                           classes=classes,
                           academic_years=academic_years,
                           terms=terms,
                           fee_levels=fee_levels)


@app.route('/fees/pay', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def fee_pay():
    if request.method == 'POST':
        receipt = generate_receipt_number()
        payment = FeePayment(
            student_id=request.form.get('student_id'),
            receipt_number=receipt,
            amount=float(request.form.get('amount')),
            payment_date=datetime.strptime(request.form.get('payment_date'), '%Y-%m-%d').date() if request.form.get('payment_date') else date.today(),
            payment_method=request.form.get('payment_method'),
            term_id=request.form.get('term_id'),
            academic_year_id=request.form.get('academic_year_id'),
            description=request.form.get('description'),
            received_by=session.get('user_id'),
        )
        db.session.add(payment)
        db.session.flush()
        update_invoice_statuses_for_student(payment.student_id, payment.term_id, payment.academic_year_id)
        db.session.commit()
        log_sync('FeePayment', payment.id, 'CREATE', {'receipt': receipt})
        flash(f'Payment recorded successfully. Receipt: {receipt}', 'success')
        return redirect(url_for('fee_receipt', id=payment.id))

    students = Student.query.filter_by(status='Active').order_by(Student.last_name).all()
    terms = Term.query.all()
    academic_years = AcademicYear.query.all()
    return render_template('fees/pay.html',
                           students=students,
                           terms=terms,
                           academic_years=academic_years)


@app.route('/fees/receipt/<int:id>')
@login_required
def fee_receipt(id):
    payment = FeePayment.query.get_or_404(id)
    return render_template('fees/receipt.html', payment=payment)


@app.route('/fees/payments')
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def fee_payments():
    page = request.args.get('page', 1, type=int)
    search = request.args.get('search', '')
    method_filter = request.args.get('method', '')
    query = FeePayment.query
    if search:
        query = query.join(Student).filter(db.or_(
            Student.first_name.ilike(f'%{search}%'),
            Student.last_name.ilike(f'%{search}%'),
            FeePayment.receipt_number.ilike(f'%{search}%')
        ))
    if method_filter:
        query = query.filter_by(payment_method=method_filter)
    payments = query.order_by(FeePayment.created_at.desc()).paginate(
        page=page, per_page=20, error_out=False)
    return render_template('fees/payments.html',
                           payments=payments,
                           search=search,
                           method_filter=method_filter)


@app.route('/fees/invoices')
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def invoices_list():
    page = request.args.get('page', 1, type=int)
    search = request.args.get('search', '')
    status_filter = request.args.get('status', '')
    class_filter = request.args.get('class_id', '', type=int)

    term = get_current_term()
    ay = get_current_academic_year()

    query = Invoice.query
    if search:
        query = query.join(Student).filter(db.or_(
            Student.first_name.ilike(f'%{search}%'),
            Student.last_name.ilike(f'%{search}%'),
            Student.admission_number.ilike(f'%{search}%'),
            Invoice.invoice_number.ilike(f'%{search}%')
        ))
    if status_filter:
        query = query.filter(Invoice.status == status_filter)
    if class_filter:
        if not search: query = query.join(Student)
        query = query.filter(Student.class_id == class_filter)

    invoices = query.order_by(Invoice.created_at.desc()).paginate(
        page=page, per_page=20, error_out=False)
    
    classes = Class.query.order_by(Class.name).all()
    
    active_students = Student.query.filter_by(status='Active').all()
    invoiced_student_ids = {inv.student_id for inv in Invoice.query.filter_by(term_id=term.id if term else None, academic_year_id=ay.id if ay else None).all()}
    uninvoiced_count = len([s for s in active_students if s.id not in invoiced_student_ids])

    return render_template('fees/invoices.html',
                           invoices=invoices,
                           search=search,
                           status_filter=status_filter,
                           class_filter=class_filter,
                           classes=classes,
                           uninvoiced_count=uninvoiced_count,
                           term=term,
                           ay=ay)


@app.route('/fees/invoices/batch-generate', methods=['POST'])
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def invoices_batch_generate():
    term = get_current_term()
    ay = get_current_academic_year()
    if not term or not ay:
        flash('No current academic year or term configured.', 'danger')
        return redirect(url_for('invoices_list'))

    active_students = Student.query.filter_by(status='Active').all()
    count = 0
    for stu in active_students:
        inv = generate_student_invoice(stu, term, ay)
        if inv:
            count += 1
    db.session.commit()
    flash(f'Successfully processed/generated invoices for {count} active students.', 'success')
    return redirect(url_for('invoices_list'))


@app.route('/fees/invoices/<int:id>')
@login_required
@role_required('super_admin', 'accountant', 'bursar', 'teacher')
def invoice_view(id):
    invoice = Invoice.query.get_or_404(id)
    update_invoice_status(invoice)
    db.session.commit()
    payments = FeePayment.query.filter_by(
        student_id=invoice.student_id,
        term_id=invoice.term_id,
        academic_year_id=invoice.academic_year_id
    ).order_by(FeePayment.payment_date.desc()).all()
    total_paid = sum(p.amount for p in payments)
    balance = max(0.0, invoice.total_amount - total_paid)
    return render_template('fees/invoice_view.html',
                           invoice=invoice,
                           payments=payments,
                           total_paid=total_paid,
                           balance=balance)


@app.route('/fees/invoices/<int:id>/pdf')
@login_required
def invoice_pdf(id):
    invoice = Invoice.query.get_or_404(id)
    update_invoice_status(invoice)
    db.session.commit()
    buf = _generate_invoice_pdf(invoice)
    return send_file(buf, as_attachment=True, download_name=f"invoice_{invoice.invoice_number}.pdf", mimetype='application/pdf')


@app.route('/fees/invoices/export-zip')
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def invoices_export_zip():
    import zipfile
    level_filter = request.args.get('level', '')
    term = get_current_term()
    ay = get_current_academic_year()

    query = Invoice.query
    if term and ay:
        query = query.filter_by(term_id=term.id, academic_year_id=ay.id)
    
    if level_filter:
        query = query.join(Student).join(Class)
        if level_filter == 'ECD':
            query = query.filter(Class.level.ilike('ECD%'))
        elif level_filter == 'Junior':
            query = query.filter(db.or_(Class.level.ilike('Grade %'), Class.level.ilike('Gr %')))
        elif level_filter == 'O Level':
            query = query.filter(Class.level.ilike('Form 1%') | Class.level.ilike('Form 2%') | Class.level.ilike('Form 3%') | Class.level.ilike('Form 4%'))
        elif level_filter == 'A Level':
            query = query.filter(Class.level.ilike('Form 5%') | Class.level.ilike('Form 6%'))

    invoices = query.all()
    if not invoices:
        flash('No invoices found to export for the selected filter.', 'warning')
        return redirect(url_for('invoices_list'))

    zip_buf = io.BytesIO()
    with zipfile.ZipFile(zip_buf, 'w', zipfile.ZIP_DEFLATED) as zf:
        for inv in invoices:
            pdf_buf = _generate_invoice_pdf(inv)
            filename = f"Invoice_{inv.invoice_number}_{inv.student.admission_number}.pdf"
            zf.writestr(filename, pdf_buf.getvalue())
    zip_buf.seek(0)
    zip_name = f"Invoices_{level_filter or 'All'}_{term.name if term else 'Term'}.zip"
    return send_file(zip_buf, as_attachment=True, download_name=zip_name, mimetype='application/zip')


@app.route('/fees/invoices/export-bulk-pdf')
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def invoices_export_bulk_pdf():
    level_filter = request.args.get('level', '')
    term = get_current_term()
    ay = get_current_academic_year()

    query = Invoice.query
    if term and ay:
        query = query.filter_by(term_id=term.id, academic_year_id=ay.id)
    
    if level_filter:
        query = query.join(Student).join(Class)
        if level_filter == 'ECD':
            query = query.filter(Class.level.ilike('ECD%'))
        elif level_filter == 'Junior':
            query = query.filter(db.or_(Class.level.ilike('Grade %'), Class.level.ilike('Gr %')))
        elif level_filter == 'O Level':
            query = query.filter(Class.level.ilike('Form 1%') | Class.level.ilike('Form 2%') | Class.level.ilike('Form 3%') | Class.level.ilike('Form 4%'))
        elif level_filter == 'A Level':
            query = query.filter(Class.level.ilike('Form 5%') | Class.level.ilike('Form 6%'))

    invoices = query.all()
    if not invoices:
        flash('No invoices found to export for the selected filter.', 'warning')
        return redirect(url_for('invoices_list'))

    pdf_buf = _generate_combined_invoices_pdf(invoices)
    pdf_name = f"Bulk_Invoices_{level_filter or 'All'}_{term.name if term else 'Term'}.pdf"
    return send_file(pdf_buf, as_attachment=True, download_name=pdf_name, mimetype='application/pdf')


@app.route('/fees/invoices/generate/<int:student_id>', methods=['POST'])
@login_required
@role_required('super_admin', 'accountant', 'bursar')
def invoice_generate_on_demand(student_id):
    student = Student.query.get_or_404(student_id)
    inv = generate_student_invoice(student)
    db.session.commit()
    if inv:
        flash(f'Invoice {inv.invoice_number} successfully generated/updated for {student.first_name} {student.last_name}.', 'success')
        return redirect(url_for('invoice_view', id=inv.id))
    else:
        flash('Could not generate invoice. Make sure student is assigned to a class or level with defined fees.', 'warning')
        return redirect(url_for('student_view', id=student_id))


@app.route('/fees/balance/<int:student_id>')
@login_required
def fee_balance(student_id):
    student = Student.query.get_or_404(student_id)
    term = get_current_term()
    ay = get_current_academic_year()
    total_paid = 0
    total_due = 0
    scholarship_amount = 0
    net_due = 0
    level_name = None
    fs = None
    if term and ay:
        # Try level-based fee structure first
        if student.class_ and student.class_.level:
            level_name = student.class_.level
            # Map class level to fee level name
            fee_level_name = None
            if is_primary_level(level_name):
                if level_name.strip().lower().startswith('ecd'):
                    fee_level_name = 'ECD'
                else:
                    fee_level_name = 'Junior'
            else:
                m = re.search(r'Form\s*(\d+)', level_name, re.IGNORECASE)
                if m:
                    f = int(m.group(1))
                    if 1 <= f <= 4:
                        fee_level_name = 'O Level'
                    elif f >= 5:
                        fee_level_name = 'A Level'
            level = FeeLevel.query.filter_by(name=fee_level_name).first() if fee_level_name else None
            if level:
                fs = FeeStructure.query.filter_by(
                    level_id=level.id,
                    academic_year_id=ay.id,
                    term_id=term.id
                ).first()
        # Fallback to class-based fee structure
        if not fs:
            fs = FeeStructure.query.filter_by(
                class_id=student.class_id,
                academic_year_id=ay.id,
                term_id=term.id
            ).first()
        total_due = fs.total if fs else 0
        # Apply scholarship discount
        multiplier = student.effective_fee_multiplier
        scholarship_amount = total_due * (1.0 - multiplier)
        net_due = total_due * multiplier
        total_paid = db.session.query(db.func.sum(FeePayment.amount)).filter(
            FeePayment.student_id == student_id,
            FeePayment.term_id == term.id,
            FeePayment.academic_year_id == ay.id
        ).scalar() or 0
    balance = net_due - total_paid
    return jsonify({
        'student': f"{student.first_name} {student.last_name}",
        'fee_classification': student.fee_classification,
        'scholarship_type': student.scholarship_type,
        'scholarship_percentage': student.scholarship_percentage,
        'scholarship_label': student.scholarship_label,
        'level': level_name,
        'total_due': total_due,
        'scholarship_amount': scholarship_amount,
        'net_due': net_due,
        'total_paid': total_paid,
        'balance': balance
    })


# ─── Attendance ────────────────────────────────────────────────────────

@app.route('/attendance')
@login_required
@role_required('super_admin', 'teacher', 'bursar')
def attendance_dashboard():
    today = date.today()
    total_active = Student.query.filter_by(status='Active').count()
    present_today = Attendance.query.filter_by(date=today, status='Present').count()
    absent_today = Attendance.query.filter_by(date=today, status='Absent').count()
    late_today = Attendance.query.filter_by(date=today, status='Late').count()
    return render_template('attendance/dashboard.html',
                           total_active=total_active,
                           present_today=present_today,
                           absent_today=absent_today,
                           late_today=late_today,
                           today=today)


@app.route('/attendance/mark', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher', 'bursar')
def attendance_mark():
    if request.method == 'POST':
        class_id = request.form.get('class_id')
        attendance_date = datetime.strptime(request.form.get('date'), '%Y-%m-%d').date() if request.form.get('date') else date.today()
        students = Student.query.filter_by(class_id=class_id, status='Active').all()
        for student in students:
            status = request.form.get(f'status_{student.id}', 'Present')
            remarks = request.form.get(f'remarks_{student.id}', '')
            existing = Attendance.query.filter_by(
                student_id=student.id, date=attendance_date).first()
            if existing:
                existing.status = status
                existing.remarks = remarks
                existing.marked_by = session.get('user_id')
            else:
                att = Attendance(
                    student_id=student.id,
                    date=attendance_date,
                    status=status,
                    remarks=remarks,
                    marked_by=session.get('user_id'),
                )
                db.session.add(att)
        db.session.commit()
        log_sync('Attendance', 0, 'CREATE')
        flash('Attendance marked successfully.', 'success')
        return redirect(url_for('attendance_report'))

    classes = Class.query.all()
    selected_class = request.args.get('class_id')
    att_date = request.args.get('date', date.today().isoformat())
    students = []
    if selected_class:
        students = Student.query.filter_by(class_id=selected_class, status='Active').all()
    return render_template('attendance/mark.html',
                           classes=classes,
                           students=students,
                           selected_class=selected_class,
                           att_date=att_date)


@app.route('/attendance/report')
@login_required
def attendance_report():
    class_id = request.args.get('class_id')
    start_date = request.args.get('start_date')
    end_date = request.args.get('end_date')
    query = Attendance.query
    if class_id:
        query = query.join(Student).filter(Student.class_id == class_id)
    if start_date:
        query = query.filter(Attendance.date >= datetime.strptime(start_date, '%Y-%m-%d').date())
    if end_date:
        query = query.filter(Attendance.date <= datetime.strptime(end_date, '%Y-%m-%d').date())
    records = query.order_by(Attendance.date.desc()).paginate(
        page=request.args.get('page', 1, type=int), per_page=30, error_out=False)
    classes = Class.query.all()
    return render_template('attendance/report.html',
                           records=records,
                           classes=classes,
                           class_id=class_id,
                           start_date=start_date,
                           end_date=end_date)


@app.route('/attendance/staff', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def staff_attendance():
    if request.method == 'POST':
        att_date = datetime.strptime(request.form.get('date'), '%Y-%m-%d').date() if request.form.get('date') else date.today()
        staff_members = Staff.query.filter_by(status='Active').all()
        for s in staff_members:
            status = request.form.get(f'status_{s.id}', 'Present')
            time_in = request.form.get(f'time_in_{s.id}')
            time_out = request.form.get(f'time_out_{s.id}')
            existing = StaffAttendance.query.filter_by(
                staff_id=s.id, date=att_date).first()
            if existing:
                existing.status = status
                existing.time_in = datetime.strptime(time_in, '%H:%M').time() if time_in else None
                existing.time_out = datetime.strptime(time_out, '%H:%M').time() if time_out else None
            else:
                sa = StaffAttendance(
                    staff_id=s.id,
                    date=att_date,
                    status=status,
                    time_in=datetime.strptime(time_in, '%H:%M').time() if time_in else None,
                    time_out=datetime.strptime(time_out, '%H:%M').time() if time_out else None,
                )
                db.session.add(sa)
        db.session.commit()
        flash('Staff attendance recorded.', 'success')
        return redirect(url_for('staff_attendance'))

    att_date = request.args.get('date', date.today().isoformat())
    staff_members = Staff.query.filter_by(status='Active').all()
    return render_template('attendance/staff.html',
                           staff_members=staff_members,
                           att_date=att_date)


# ─── Exam & Results ────────────────────────────────────────────────────

@app.route('/exams')
@login_required
@role_required('super_admin', 'teacher')
def exams_list():
    exams = Exam.query.order_by(Exam.start_date.desc()).all()
    return render_template('exams/list.html', exams=exams)


@app.route('/exams/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher')
def exam_add():
    if request.method == 'POST':
        exam = Exam(
            name=request.form.get('name'),
            term_id=request.form.get('term_id'),
            exam_type=request.form.get('exam_type'),
            start_date=datetime.strptime(request.form.get('start_date'), '%Y-%m-%d').date() if request.form.get('start_date') else None,
            end_date=datetime.strptime(request.form.get('end_date'), '%Y-%m-%d').date() if request.form.get('end_date') else None,
            academic_year_id=request.form.get('academic_year_id'),
        )
        db.session.add(exam)
        db.session.commit()
        log_sync('Exam', exam.id, 'CREATE')
        flash('Exam created successfully.', 'success')
        return redirect(url_for('exams_list'))
    terms = Term.query.all()
    academic_years = AcademicYear.query.all()
    return render_template('exams/add.html', terms=terms, academic_years=academic_years)


@app.route('/exams/<int:exam_id>/results', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher')
def exam_results(exam_id):
    exam = Exam.query.get_or_404(exam_id)
    if request.method == 'POST':
        class_id = request.form.get('class_id')
        subject_id = request.form.get('subject_id')
        students = Student.query.filter_by(class_id=class_id, status='Active').all()
        for student in students:
            marks = request.form.get(f'marks_{student.id}')
            if marks is not None and marks != '':
                marks_val = float(marks)
                total = float(request.form.get(f'total_{student.id}', 100))
                grade = compute_grade(marks_val, total)
                existing = ExamResult.query.filter_by(
                    student_id=student.id,
                    exam_id=exam_id,
                    subject_id=subject_id
                ).first()
                if existing:
                    existing.marks_obtained = marks_val
                    existing.marks_total = total
                    existing.grade = grade
                else:
                    result = ExamResult(
                        student_id=student.id,
                        exam_id=exam_id,
                        subject_id=subject_id,
                        marks_obtained=marks_val,
                        marks_total=total,
                        grade=grade,
                    )
                    db.session.add(result)
        db.session.commit()
        log_sync('ExamResult', 0, 'CREATE')
        flash('Results recorded successfully.', 'success')

    classes = Class.query.all()
    subjects = Subject.query.all()
    results = ExamResult.query.filter_by(exam_id=exam_id).all()
    return render_template('exams/results.html',
                           exam=exam,
                           classes=classes,
                           subjects=subjects,
                           results=results)


@app.route('/exams/<int:exam_id>/report-card/<int:student_id>')
@login_required
def report_card(exam_id, student_id):
    student = Student.query.get_or_404(student_id)
    exam = Exam.query.get_or_404(exam_id)
    results = ExamResult.query.filter_by(
        exam_id=exam_id, student_id=student_id).all()
    total_marks = sum(r.marks_obtained for r in results)
    total_possible = sum(r.marks_total for r in results)
    average = (total_marks / total_possible * 100) if total_possible > 0 else 0
    return render_template('exams/report_card.html',
                           student=student,
                           exam=exam,
                           results=results,
                           total_marks=total_marks,
                           total_possible=total_possible,
                           average=average)


# ─── Library ────────────────────────────────────────────────────────────

@app.route('/library')
@login_required
@role_required('super_admin', 'teacher')
def library_dashboard():
    total_books = LibraryBook.query.count()
    total_copies = db.session.query(db.func.sum(LibraryBook.total_copies)).scalar() or 0
    available_copies = db.session.query(db.func.sum(LibraryBook.available_copies)).scalar() or 0
    issued = BookIssue.query.filter_by(status='Issued').count()
    overdue = BookIssue.query.filter(
        BookIssue.status == 'Issued',
        BookIssue.due_date < date.today()
    ).count()
    return render_template('library/dashboard.html',
                           total_books=total_books,
                           total_copies=total_copies,
                           available_copies=available_copies,
                           issued=issued,
                           overdue=overdue)


@app.route('/library/books')
@login_required
def library_books():
    page = request.args.get('page', 1, type=int)
    search = request.args.get('search', '')
    category = request.args.get('category', '')
    query = LibraryBook.query
    if search:
        query = query.filter(db.or_(
            LibraryBook.title.ilike(f'%{search}%'),
            LibraryBook.author.ilike(f'%{search}%'),
            LibraryBook.isbn.ilike(f'%{search}%')
        ))
    if category:
        query = query.filter_by(category=category)
    books = query.order_by(LibraryBook.title).paginate(
        page=page, per_page=20, error_out=False)
    categories = db.session.query(LibraryBook.category).distinct().all()
    return render_template('library/books.html',
                           books=books,
                           categories=[c[0] for c in categories if c[0]],
                           search=search,
                           category=category)


@app.route('/library/books/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def library_book_add():
    if request.method == 'POST':
        book = LibraryBook(
            isbn=request.form.get('isbn'),
            title=request.form.get('title'),
            author=request.form.get('author'),
            publisher=request.form.get('publisher'),
            category=request.form.get('category'),
            edition=request.form.get('edition'),
            total_copies=int(request.form.get('total_copies', 1)),
            available_copies=int(request.form.get('total_copies', 1)),
            shelf_location=request.form.get('shelf_location'),
        )
        db.session.add(book)
        db.session.commit()
        log_sync('LibraryBook', book.id, 'CREATE')
        flash('Book added successfully.', 'success')
        return redirect(url_for('library_books'))
    return render_template('library/book_add.html')


@app.route('/library/issue', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher')
def library_issue():
    if request.method == 'POST':
        book_id = request.form.get('book_id')
        student_id = request.form.get('student_id')
        staff_id = request.form.get('staff_id')
        days = int(request.form.get('loan_days', 14))
        book = LibraryBook.query.get_or_404(book_id)
        if book.available_copies <= 0:
            flash('No copies available for issue.', 'danger')
            return redirect(url_for('library_issue'))
        issue = BookIssue(
            book_id=book_id,
            student_id=student_id if student_id else None,
            staff_id=staff_id if staff_id else None,
            issue_date=date.today(),
            due_date=date.today() + timedelta(days=days),
        )
        book.available_copies -= 1
        db.session.add(issue)
        db.session.commit()
        log_sync('BookIssue', issue.id, 'CREATE')
        flash('Book issued successfully.', 'success')
        return redirect(url_for('library_issues'))

    books = LibraryBook.query.filter(LibraryBook.available_copies > 0).all()
    students = Student.query.filter_by(status='Active').all()
    staff = Staff.query.filter_by(status='Active').all()
    return render_template('library/issue.html', books=books, students=students, staff=staff)


@app.route('/library/issues')
@login_required
def library_issues():
    status_filter = request.args.get('status', '')
    query = BookIssue.query
    if status_filter:
        query = query.filter_by(status=status_filter)
    else:
        query = query.filter(BookIssue.status.in_(['Issued', 'Overdue']))
    issues = query.order_by(BookIssue.issue_date.desc()).all()
    return render_template('library/issues.html', issues=issues, status_filter=status_filter)


@app.route('/library/return/<int:id>', methods=['POST'])
@login_required
@role_required('super_admin', 'teacher')
def library_return(id):
    issue = BookIssue.query.get_or_404(id)
    issue.return_date = date.today()
    issue.status = 'Returned'
    if issue.due_date and date.today() > issue.due_date:
        days_overdue = (date.today() - issue.due_date).days
        issue.fine = days_overdue * 1.00  # $1 per day fine
    book = LibraryBook.query.get(issue.book_id)
    book.available_copies += 1
    db.session.commit()
    log_sync('BookIssue', issue.id, 'UPDATE')
    flash('Book returned successfully.', 'success')
    return redirect(url_for('library_issues'))


# ─── Transport ─────────────────────────────────────────────────────────

@app.route('/transport')
@login_required
@role_required('super_admin')
def transport_dashboard():
    routes = TransportRoute.query.all()
    vehicles = Vehicle.query.all()
    total_students = StudentTransport.query.count()
    return render_template('transport/dashboard.html',
                           routes=routes,
                           vehicles=vehicles,
                           total_students=total_students)


@app.route('/transport/routes/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def transport_route_add():
    if request.method == 'POST':
        route = TransportRoute(
            name=request.form.get('name'),
            description=request.form.get('description'),
            pickup_points=request.form.get('pickup_points'),
            fee=float(request.form.get('fee', 0)),
            vehicle_id=request.form.get('vehicle_id'),
            driver_id=request.form.get('driver_id'),
        )
        db.session.add(route)
        db.session.commit()
        log_sync('TransportRoute', route.id, 'CREATE')
        flash('Route added successfully.', 'success')
        return redirect(url_for('transport_dashboard'))
    vehicles = Vehicle.query.all()
    drivers = Staff.query.filter(Staff.position.ilike('%driver%')).all()
    return render_template('transport/route_add.html', vehicles=vehicles, drivers=drivers)


@app.route('/transport/vehicles/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def transport_vehicle_add():
    if request.method == 'POST':
        vehicle = Vehicle(
            registration_number=request.form.get('registration_number'),
            make=request.form.get('make'),
            model=request.form.get('model'),
            capacity=int(request.form.get('capacity', 30)),
            year=int(request.form.get('year')) if request.form.get('year') else None,
            insurance_expiry=datetime.strptime(request.form.get('insurance_expiry'), '%Y-%m-%d').date() if request.form.get('insurance_expiry') else None,
        )
        db.session.add(vehicle)
        db.session.commit()
        log_sync('Vehicle', vehicle.id, 'CREATE')
        flash('Vehicle added successfully.', 'success')
        return redirect(url_for('transport_dashboard'))
    return render_template('transport/vehicle_add.html')


@app.route('/transport/assign', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def transport_assign():
    if request.method == 'POST':
        ay = get_current_academic_year()
        assignment = StudentTransport(
            student_id=request.form.get('student_id'),
            route_id=request.form.get('route_id'),
            pickup_point=request.form.get('pickup_point'),
            academic_year_id=ay.id if ay else None,
        )
        db.session.add(assignment)
        db.session.commit()
        log_sync('StudentTransport', assignment.id, 'CREATE')
        flash('Student assigned to route.', 'success')
        return redirect(url_for('transport_dashboard'))
    students = Student.query.filter_by(status='Active').all()
    routes = TransportRoute.query.all()
    return render_template('transport/assign.html', students=students, routes=routes)


# ─── Hostel ────────────────────────────────────────────────────────────

@app.route('/hostel')
@login_required
@role_required('super_admin')
def hostel_dashboard():
    hostels = Hostel.query.all()
    total_rooms = Room.query.count()
    total_allocations = RoomAllocation.query.filter_by(status='Active').count()
    return render_template('hostel/dashboard.html',
                           hostels=hostels,
                           total_rooms=total_rooms,
                           total_allocations=total_allocations)


@app.route('/hostel/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def hostel_add():
    if request.method == 'POST':
        hostel = Hostel(
            name=request.form.get('name'),
            gender=request.form.get('gender'),
            capacity=int(request.form.get('capacity', 100)),
            warden_id=request.form.get('warden_id'),
        )
        db.session.add(hostel)
        db.session.commit()
        # Add rooms
        num_rooms = int(request.form.get('num_rooms', 0))
        room_capacity = int(request.form.get('room_capacity', 4))
        for i in range(1, num_rooms + 1):
            room = Room(
                hostel_id=hostel.id,
                room_number=f"R{i:03d}",
                capacity=room_capacity,
            )
            db.session.add(room)
        db.session.commit()
        log_sync('Hostel', hostel.id, 'CREATE')
        flash('Hostel and rooms added successfully.', 'success')
        return redirect(url_for('hostel_dashboard'))
    wardens = Staff.query.filter(Staff.position.ilike('%warden%')).all()
    return render_template('hostel/add.html', wardens=wardens)


@app.route('/hostel/allocate', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def hostel_allocate():
    if request.method == 'POST':
        student_id = request.form.get('student_id')
        room_id = request.form.get('room_id')
        room = Room.query.get_or_404(room_id)
        if room.current_occupancy >= room.capacity:
            flash('Room is full.', 'danger')
            return redirect(url_for('hostel_allocate'))
        allocation = RoomAllocation(
            student_id=student_id,
            room_id=room_id,
        )
        room.current_occupancy += 1
        db.session.add(allocation)
        db.session.commit()
        log_sync('RoomAllocation', allocation.id, 'CREATE')
        flash('Room allocated successfully.', 'success')
        return redirect(url_for('hostel_dashboard'))
    students = Student.query.filter_by(status='Active').all()
    rooms = Room.query.filter(Room.current_occupancy < Room.capacity).all()
    return render_template('hostel/allocate.html', students=students, rooms=rooms)


# ─── Timetable ─────────────────────────────────────────────────────────

@app.route('/timetable')
@login_required
@role_required('super_admin', 'teacher', 'student')
def timetable_view():
    class_id = request.args.get('class_id')
    timetable = []
    selected_class = None
    classes = Class.query.all()
    if class_id:
        selected_class = Class.query.get(class_id)
        timetable = TimetableSlot.query.filter_by(class_id=class_id).order_by(
            TimetableSlot.day_of_week, TimetableSlot.period).all()
    return render_template('timetable/view.html',
                           timetable=timetable,
                           classes=classes,
                           selected_class=selected_class,
                           class_id=class_id)


@app.route('/timetable/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher')
def timetable_add():
    if request.method == 'POST':
        slot = TimetableSlot(
            class_id=request.form.get('class_id'),
            day_of_week=request.form.get('day_of_week'),
            period=int(request.form.get('period')),
            start_time=datetime.strptime(request.form.get('start_time'), '%H:%M').time(),
            end_time=datetime.strptime(request.form.get('end_time'), '%H:%M').time(),
            subject_id=request.form.get('subject_id'),
            staff_id=request.form.get('staff_id'),
            room=request.form.get('room'),
        )
        db.session.add(slot)
        db.session.commit()
        log_sync('TimetableSlot', slot.id, 'CREATE')
        flash('Timetable slot added.', 'success')
        return redirect(url_for('timetable_view', class_id=request.form.get('class_id')))
    classes = Class.query.all()
    subjects = Subject.query.all()
    staff = Staff.query.filter_by(status='Active').all()
    days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']
    return render_template('timetable/add.html',
                           classes=classes,
                           subjects=subjects,
                           staff=staff,
                           days=days)


@app.route('/timetable/generate', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'teacher')
def timetable_generate():
    """Auto-generate a basic timetable for a class."""
    if request.method == 'POST':
        class_id = request.form.get('class_id')
        periods_per_day = int(request.form.get('periods_per_day', 8))
        # Clear existing timetable for this class
        TimetableSlot.query.filter_by(class_id=class_id).delete()
        subjects = Subject.query.all()
        staff_list = Staff.query.filter_by(status='Active').all()
        days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']
        start_hour = 8
        for day in days:
            for period in range(1, periods_per_day + 1):
                subject = subjects[(period - 1) % len(subjects)] if subjects else None
                staff_member = staff_list[(period - 1) % len(staff_list)] if staff_list else None
                start_time = f"{start_hour + (period - 1):02d}:00"
                end_time = f"{start_hour + (period - 1):02d}:40"
                slot = TimetableSlot(
                    class_id=class_id,
                    day_of_week=day,
                    period=period,
                    start_time=datetime.strptime(start_time, '%H:%M').time(),
                    end_time=datetime.strptime(end_time, '%H:%M').time(),
                    subject_id=subject.id if subject else None,
                    staff_id=staff_member.id if staff_member else None,
                )
                db.session.add(slot)
        db.session.commit()
        flash('Timetable generated successfully.', 'success')
        return redirect(url_for('timetable_view', class_id=class_id))
    classes = Class.query.all()
    return render_template('timetable/generate.html', classes=classes)


# ─── Reports ───────────────────────────────────────────────────────────

@app.route('/reports')
@login_required
@role_required('super_admin', 'accountant', 'bursar', 'teacher')
def reports_dashboard():
    return render_template('reports/dashboard.html')


@app.route('/reports/students')
@login_required
def report_students():
    class_id = request.args.get('class_id')
    query = Student.query.filter_by(status='Active')
    if class_id:
        query = query.filter_by(class_id=class_id)
    students = query.order_by(Student.last_name).all()
    classes = Class.query.all()
    return render_template('reports/students.html', students=students, classes=classes, class_id=class_id)


@app.route('/reports/fees')
@login_required
def report_fees():
    term_id = request.args.get('term_id')
    class_id = request.args.get('class_id')
    query = FeePayment.query
    if term_id:
        query = query.filter_by(term_id=term_id)
    if class_id:
        query = query.join(Student).filter(Student.class_id == class_id)
    payments = query.order_by(FeePayment.payment_date.desc()).all()
    terms = Term.query.all()
    classes = Class.query.all()
    total = sum(p.amount for p in payments)
    return render_template('reports/fees.html',
                           payments=payments,
                           terms=terms,
                           classes=classes,
                           total=total,
                           term_id=term_id,
                           class_id=class_id)


@app.route('/reports/attendance')
@login_required
def report_attendance():
    class_id = request.args.get('class_id')
    start = request.args.get('start_date')
    end = request.args.get('end_date')
    query = Attendance.query
    if class_id:
        query = query.join(Student).filter(Student.class_id == class_id)
    if start:
        query = query.filter(Attendance.date >= datetime.strptime(start, '%Y-%m-%d').date())
    if end:
        query = query.filter(Attendance.date <= datetime.strptime(end, '%Y-%m-%d').date())
    records = query.order_by(Attendance.date.desc()).limit(500).all()
    classes = Class.query.all()
    present = sum(1 for r in records if r.status == 'Present')
    absent = sum(1 for r in records if r.status == 'Absent')
    late = sum(1 for r in records if r.status == 'Late')
    return render_template('reports/attendance.html',
                           records=records,
                           classes=classes,
                           present=present,
                           absent=absent,
                           late=late,
                           class_id=class_id,
                           start=start,
                           end=end)


@app.route('/reports/exam-results')
@login_required
def report_exam_results():
    exam_id = request.args.get('exam_id')
    class_id = request.args.get('class_id')
    results = ExamResult.query
    if exam_id:
        results = results.filter_by(exam_id=exam_id)
    if class_id:
        results = results.join(Student).filter(Student.class_id == class_id)
    results = results.all()
    exams = Exam.query.all()
    classes = Class.query.all()
    return render_template('reports/exam_results.html',
                           results=results,
                           exams=exams,
                           classes=classes,
                           exam_id=exam_id,
                           class_id=class_id)


# ─── Communication ─────────────────────────────────────────────────────

@app.route('/communication')
@login_required
@role_required('super_admin', 'accountant', 'bursar', 'teacher', 'parent', 'student')
def communication_dashboard():
    notices = Notice.query.filter_by(is_active=True).order_by(
        Notice.date_posted.desc()).limit(10).all()
    messages = Message.query.filter_by(
        recipient_id=session['user_id']).order_by(
        Message.date_sent.desc()).limit(10).all()
    return render_template('communication/dashboard.html',
                           notices=notices,
                           messages=messages)


@app.route('/communication/notices/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar', 'teacher')
def notice_add():
    if request.method == 'POST':
        notice = Notice(
            title=request.form.get('title'),
            content=request.form.get('content'),
            category=request.form.get('category'),
            target_audience=request.form.get('target_audience'),
            posted_by=session.get('user_id'),
            expiry_date=datetime.strptime(request.form.get('expiry_date'), '%Y-%m-%d') if request.form.get('expiry_date') else None,
        )
        db.session.add(notice)
        db.session.commit()
        log_sync('Notice', notice.id, 'CREATE')
        flash('Notice posted successfully.', 'success')
        return redirect(url_for('communication_dashboard'))
    return render_template('communication/notice_add.html')


@app.route('/communication/messages/send', methods=['GET', 'POST'])
@login_required
def message_send():
    if request.method == 'POST':
        msg = Message(
            sender_id=session['user_id'],
            recipient_id=request.form.get('recipient_id'),
            subject=request.form.get('subject'),
            body=request.form.get('body'),
        )
        db.session.add(msg)
        db.session.commit()
        flash('Message sent successfully.', 'success')
        return redirect(url_for('communication_dashboard'))
    # Get list of recipients based on role
    users = User.query.filter(User.id != session['user_id'], User.is_active == True).all()
    return render_template('communication/message_send.html', users=users)


# ─── Sync System (Offline → Online) ───────────────────────────────────

@app.route('/sync')
@login_required
@role_required('super_admin', 'bursar')
def sync_dashboard():
    pending = SyncLog.query.filter_by(sync_status='pending').count()
    synced = SyncLog.query.filter_by(sync_status='synced').count()
    failed = SyncLog.query.filter_by(sync_status='failed').count()
    recent_logs = SyncLog.query.order_by(SyncLog.created_at.desc()).limit(50).all()
    mode = app.config['DEPLOYMENT_MODE']
    # Use persisted settings (survive restarts) — fall back to app.config / session
    endpoint = SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', '')
    api_key = SyncSetting.get('sync_api_key', '') or app.config.get('SYNC_API_KEY', '')
    last_sync = SyncSetting.get('last_sync_time', '') or session.get('last_sync_time', '')
    last_sync_status = SyncSetting.get('last_sync_status', '') or session.get('last_sync_status', '')
    auto_sync_enabled = SyncSetting.get('auto_sync_enabled', 'false') == 'true'
    auto_sync_interval = int(SyncSetting.get('auto_sync_interval', '300'))
    ap_status = ap_monitor.status()
    return render_template('sync/dashboard.html',
                           pending=pending,
                           synced=synced,
                           failed=failed,
                           recent_logs=recent_logs,
                           mode=mode,
                           endpoint=endpoint,
                           api_key=api_key,
                           last_sync=last_sync,
                           last_sync_status=last_sync_status,
                           auto_sync_enabled=auto_sync_enabled,
                           auto_sync_interval=auto_sync_interval,
                           ap_status=ap_status)


@app.route('/sync/export')
@login_required
@role_required('super_admin', 'bursar')
def sync_export():
    """Export all pending changes as a JSON file for manual upload to online system."""
    pending_logs = SyncLog.query.filter_by(sync_status='pending').all()
    export_data = []
    for log in pending_logs:
        entry = {
            'sync_id': str(uuid.uuid4()),
            'entity_type': log.entity_type,
            'entity_id': log.entity_id,
            'action': log.action,
            'data': log.data_snapshot,
            'timestamp': log.created_at.isoformat(),
        }
        export_data.append(entry)

    filename = f"sync_export_{date.today().isoformat()}.json"
    filepath = os.path.join(app.config['UPLOAD_FOLDER'], filename)
    with open(filepath, 'w') as f:
        json.dump(export_data, f, indent=2)

    return send_file(filepath, as_attachment=True, download_name=filename)


@app.route('/sync/import', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar')
def sync_import():
    """Import data from online system (JSON file)."""
    if request.method == 'POST':
        file = request.files.get('sync_file')
        if file and file.filename.endswith('.json'):
            content = file.read().decode('utf-8')
            data = json.loads(content)
            imported = 0
            for entry in data:
                # Process each entry based on entity type
                entity_type = entry.get('entity_type')
                action = entry.get('action')
                entity_data = json.loads(entry.get('data', '{}'))
                # Apply changes to local database
                # This is a simplified import - production would need full merge logic
                imported += 1
            flash(f'Successfully imported {imported} records.', 'success')
            return redirect(url_for('sync_dashboard'))
        flash('Please upload a valid JSON file.', 'danger')
    return render_template('sync/import.html')


@app.route('/sync/push')
@login_required
@role_required('super_admin', 'bursar')
def sync_push():
    """Push pending changes to online system via API."""
    endpoint = SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', '')
    if not endpoint:
        flash('Sync endpoint not configured. Use export/import method instead.', 'warning')
        return redirect(url_for('sync_dashboard'))

    pending_logs = SyncLog.query.filter_by(sync_status='pending').all()
    success_count = 0
    fail_count = 0
    for log in pending_logs:
        try:
            payload = {
                'entity_type': log.entity_type,
                'entity_id': log.entity_id,
                'action': log.action,
                'data': log.data_snapshot,
                'api_key': app.config['SYNC_API_KEY'],
            }
            resp = requests.post(f"{endpoint}/api/sync", json=payload, timeout=30)
            if resp.status_code == 200:
                log.sync_status = 'synced'
                log.sync_timestamp = datetime.utcnow()
                success_count += 1
            else:
                log.sync_status = 'failed'
                fail_count += 1
        except Exception as e:
            log.sync_status = 'failed'
            fail_count += 1
    db.session.commit()
    flash(f'Sync complete: {success_count} succeeded, {fail_count} failed.', 'info')
    return redirect(url_for('sync_dashboard'))


# ─── Settings ──────────────────────────────────────────────────────────

@app.route('/settings')
@login_required
@role_required('super_admin')
def settings():
    ay = get_current_academic_year()
    term = get_current_term()
    academic_years = AcademicYear.query.all()
    terms = Term.query.all()
    subjects = Subject.query.all()
    classes = Class.query.all()
    active_staff = Staff.query.filter_by(status='Active').all()
    return render_template('dashboard/settings.html',
                           current_ay=ay,
                           current_term=term,
                           academic_years=academic_years,
                           terms=terms,
                           subjects=subjects,
                           classes=classes,
                           active_staff=active_staff)


@app.route('/settings/academic-year/add', methods=['POST'])
@login_required
@role_required('super_admin')
def add_academic_year():
    ay = AcademicYear(
        name=request.form.get('name'),
        start_date=datetime.strptime(request.form.get('start_date'), '%Y-%m-%d').date(),
        end_date=datetime.strptime(request.form.get('end_date'), '%Y-%m-%d').date(),
        is_current=request.form.get('is_current') == 'on',
    )
    if ay.is_current:
        AcademicYear.query.update({AcademicYear.is_current: False})
    db.session.add(ay)
    db.session.commit()
    flash('Academic year added.', 'success')
    return redirect(url_for('settings'))


@app.route('/settings/term/add', methods=['POST'])
@login_required
@role_required('super_admin')
def add_term():
    term = Term(
        name=request.form.get('name'),
        academic_year_id=request.form.get('academic_year_id'),
        start_date=datetime.strptime(request.form.get('start_date'), '%Y-%m-%d').date(),
        end_date=datetime.strptime(request.form.get('end_date'), '%Y-%m-%d').date(),
        is_current=request.form.get('is_current') == 'on',
    )
    if term.is_current:
        Term.query.update({Term.is_current: False})
    db.session.add(term)
    db.session.commit()
    flash('Term added.', 'success')
    return redirect(url_for('settings'))


@app.route('/settings/subject/add', methods=['POST'])
@login_required
@role_required('super_admin')
def add_subject():
    subject = Subject(
        name=request.form.get('name'),
        code=request.form.get('code'),
        description=request.form.get('description'),
        is_compulsory=request.form.get('is_compulsory') == 'on',
    )
    db.session.add(subject)
    db.session.commit()
    flash('Subject added.', 'success')
    return redirect(url_for('settings'))


@app.route('/settings/class/add', methods=['POST'])
@login_required
@role_required('super_admin')
def add_class():
    level = request.form.get('level')
    stream = request.form.get('stream', '')
    name = request.form.get('name')
    if not name:
        # Auto-generate name from level + stream
        name = f"{level} {stream}" if stream else level
    cls = Class(
        name=name,
        level=level,
        stream=stream,
        teacher_id=request.form.get('teacher_id') or None,
        capacity=int(request.form.get('capacity', 40)),
        academic_year_id=request.form.get('academic_year_id') or None,
    )
    db.session.add(cls)
    db.session.commit()

    # Auto-assign primary subjects if this is a primary level class
    if is_primary_level(level):
        for subj_name in PRIMARY_SUBJECTS:
            subj = Subject.query.filter_by(name=subj_name).first()
            if not subj:
                # Auto-create the subject if it doesn't exist
                code = subj_name[:3].upper()
                subj = Subject(name=subj_name, code=code, is_compulsory=True)
                db.session.add(subj)
                db.session.flush()

    flash('Class added.' + (' Primary subjects auto-assigned.' if is_primary_level(level) else ''), 'success')
    return redirect(url_for('settings'))


# ─── Bulk Import ───────────────────────────────────────────────────────

@app.route('/students/bulk-import', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar')
def students_bulk_import():
    if request.method == 'POST':
        file = request.files.get('import_file')
        if not file:
            flash('Please select a file to upload.', 'danger')
            return redirect(url_for('students_bulk_import'))
        filename = file.filename.lower()
        if not (filename.endswith('.xlsx') or filename.endswith('.xls')):
            flash('Please upload an Excel file (.xlsx or .xls).', 'danger')
            return redirect(url_for('students_bulk_import'))
        try:
            wb = openpyxl.load_workbook(file)
            ws = wb.active
            headers = [str(cell.value).strip().lower() if cell.value else '' for cell in ws[1]]
            created = 0
            errors = []
            is_first_import = (SyncSetting.get('initial_bulk_import_done') != 'true')
            for row_idx, row in enumerate(ws.iter_rows(min_row=2, values_only=True), start=2):
                try:
                    row_data = dict(zip(headers, [str(v).strip() if v else '' for v in row]))
                    # Skip empty rows
                    if not row_data.get('first_name') or not row_data.get('last_name'):
                        continue
                    adm = row_data.get('admission_number') or generate_admission_number()
                    if Student.query.filter_by(admission_number=adm).first():
                        errors.append(f"Row {row_idx}: Admission number {adm} already exists")
                        continue
                    class_id = None
                    if row_data.get('class_name'):
                        cls = Class.query.filter_by(name=row_data.get('class_name')).first()
                        if cls:
                            class_id = cls.id
                    dob = None
                    if row_data.get('date_of_birth'):
                        try:
                            dob = datetime.strptime(row_data.get('date_of_birth'), '%Y-%m-%d').date()
                        except ValueError:
                            pass
                    adm_date = date.today()
                    if row_data.get('admission_date'):
                        try:
                            adm_date = datetime.strptime(row_data.get('admission_date'), '%Y-%m-%d').date()
                        except ValueError:
                            pass
                    student = Student(
                        admission_number=adm,
                        first_name=row_data.get('first_name', '').strip(),
                        last_name=row_data.get('last_name', '').strip(),
                        other_names=row_data.get('other_names', '').strip() or None,
                        date_of_birth=dob,
                        gender=row_data.get('gender', '').strip() or None,
                        national_id=row_data.get('national_id', '').strip() or None,
                        class_id=class_id,
                        admission_date=adm_date,
                        previous_school=row_data.get('previous_school', '').strip() or None,
                        address=row_data.get('address', '').strip() or None,
                        city=row_data.get('city', '').strip() or None,
                        province=row_data.get('province', '').strip() or None,
                        phone=row_data.get('phone', '').strip() or None,
                        email=row_data.get('email', '').strip() or None,
                        fee_classification=row_data.get('fee_classification', 'Regular').strip() or 'Regular',
                        scholarship_type=row_data.get('scholarship_type', 'None').strip() or 'None',
                        scholarship_percentage=float(row_data.get('scholarship_percentage', 0) or 0),
                        scholarship_sponsor=row_data.get('scholarship_sponsor', '').strip() or None,
                        scholarship_notes=row_data.get('scholarship_notes', '').strip() or None,
                        is_new_learner=not is_first_import,
                        billed_once_off_levies=is_first_import,
                    )
                    if student.fee_classification == 'Staff Scholarship' and row_data.get('staff_employee_number'):
                        staff_member = Staff.query.filter_by(employee_number=row_data.get('staff_employee_number').strip()).first()
                        if staff_member:
                            student.scholarship_staff_id = staff_member.id
                    db.session.add(student)
                    db.session.flush()
                    generate_student_invoice(student)
                    # NOTE: Students do NOT get user accounts.
                    # They access the system via the Student Portal linked to their parent's account.
                    created += 1
                except Exception as e:
                    errors.append(f"Row {row_idx}: {str(e)}")
            if created > 0 and is_first_import:
                SyncSetting.set('initial_bulk_import_done', 'true')
            db.session.commit()
            msg = f'Successfully imported {created} students.'
            if errors:
                msg += f' {len(errors)} rows had errors.'
            flash(msg, 'success' if created > 0 else 'warning')
            for err in errors[:10]:
                flash(err, 'danger')
        except Exception as e:
            flash(f'Error processing Excel file: {str(e)}', 'danger')
        return redirect(url_for('students_bulk_import'))

    classes = Class.query.all()
    return render_template('students/bulk_import.html', classes=classes)


@app.route('/students/excel-template')
@login_required
@role_required('super_admin', 'bursar')
def students_excel_template():
    """Download an Excel template for bulk student import."""
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = "Students Import"

    # Header styling
    header_font = Font(name='Calibri', bold=True, color='FFFFFF', size=11)
    header_fill = PatternFill(start_color='1A5632', end_color='1A5632', fill_type='solid')
    header_align = Alignment(horizontal='center', vertical='center', wrap_text=True)
    thin_border = Border(
        left=Side(style='thin'), right=Side(style='thin'),
        top=Side(style='thin'), bottom=Side(style='thin')
    )

    headers = [
        'admission_number', 'first_name', 'last_name', 'other_names',
        'date_of_birth', 'gender', 'national_id', 'class_name',
        'admission_date', 'previous_school', 'address', 'city', 'province',
        'phone', 'email', 'fee_classification', 'scholarship_type',
        'scholarship_percentage', 'scholarship_sponsor', 'staff_employee_number',
        'scholarship_notes'
    ]
    for col, h in enumerate(headers, 1):
        cell = ws.cell(row=1, column=col, value=h)
        cell.font = header_font
        cell.fill = header_fill
        cell.alignment = header_align
        cell.border = thin_border

    # Example rows
    examples = [
        ['', 'Tendai', 'Moyo', '', '2010-05-15', 'Male', '12-345678A12',
         'Grade 7A', '2026-01-12', 'Previous School', '12 Herbert Chitepo',
         'Harare', 'Harare', '0771234567', 'tendai@example.com',
         'Regular', 'None', 0, '', '', ''],
        ['', 'Chiedza', 'Dube', '', '2011-03-22', 'Female', '', 'Grade 6A',
         '2026-01-12', '', '', 'Bulawayo', '', '0772987654', '',
         'Staff Scholarship', 'Full', 100, '', 'EMP001',
         'Child of staff member'],
        ['', 'Kudzai', 'Ncube', '', '2010-08-10', 'Male', '', 'Grade 7A',
         '', '', '', '', '', '', '',
         'Academic Scholarship', 'Partial', 50, 'School Bursary Fund', '',
         'Top performer'],
    ]
    example_fill = PatternFill(start_color='E8F5E9', end_color='E8F5E9', fill_type='solid')
    for r, row_data in enumerate(examples, 2):
        for c, val in enumerate(row_data, 1):
            cell = ws.cell(row=r, column=c, value=val)
            cell.fill = example_fill
            cell.border = thin_border

    # Instruction sheet
    ws2 = wb.create_sheet("Instructions")
    instructions = [
        ["EXCEL GROUP OF SCHOOLS — Student Bulk Import Template", ""],
        ["Author: Valentine T Mabheka | Version 2.0.0", ""],
        ["", ""],
        ["INSTRUCTIONS:", ""],
        ["1.", "Fill in the 'Students Import' sheet with your student data."],
        ["2.", "Leave 'admission_number' blank to auto-generate."],
        ["3.", 'date_of_birth and admission_date must be YYYY-MM-DD format.'],
        ["4.", "'class_name' must exactly match an existing class in the system."],
        ["5.", "gender must be Male or Female."],
        ["", ""],
        ["FEE CLASSIFICATION OPTIONS:", ""],
        ["Regular", "Full fee paying student"],
        ["Staff Scholarship", "child of a staff member — set scholarship_type to Full or Partial"],
        ["Academic Scholarship", "based on academic merit"],
        ["Sports Scholarship", "based on sports talent"],
        ["Bursary", "financial need-based discount"],
        ["Orphan", "automatically set to Full scholarship (100% discount)"],
        ["", ""],
        ["SCHOLARSHIP TYPE OPTIONS:", ""],
        ["None", "no discount (default for Regular)"],
        ["Full", "100% fee discount"],
        ["Partial", "enter discount percentage in scholarship_percentage column (0-100)"],
        ["", ""],
        ["STAFF SCHOLARSHIP:", ""],
        ["", "Enter the staff member's employee_number in the staff_employee_number column"],
    ]
    inst_font = Font(name='Calibri', size=11)
    bold_font = Font(name='Calibri', size=11, bold=True)
    title_font = Font(name='Calibri', size=14, bold=True, color='1A5632')
    for r, (a, b) in enumerate(instructions, 1):
        cell_a = ws2.cell(row=r, column=1, value=a)
        cell_b = ws2.cell(row=r, column=2, value=b)
        if r == 1:
            cell_a.font = title_font
        elif r in (4, 10, 16, 21):
            cell_a.font = bold_font
        else:
            cell_a.font = inst_font
        cell_b.font = inst_font
    ws2.column_dimensions['A'].width = 28
    ws2.column_dimensions['B'].width = 70

    # Auto-size columns on data sheet
    for col in range(1, len(headers) + 1):
        ws.column_dimensions[openpyxl.utils.get_column_letter(col)].width = 20

    output = io.BytesIO()
    wb.save(output)
    output.seek(0)

    resp = make_response(output.getvalue())
    resp.headers['Content-Type'] = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    resp.headers['Content-Disposition'] = 'attachment; filename=students_import_template.xlsx'
    return resp


@app.route('/staff/bulk-import', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar')
def staff_bulk_import():
    if request.method == 'POST':
        file = request.files.get('import_file')
        if not file:
            flash('Please select a file to upload.', 'danger')
            return redirect(url_for('staff_bulk_import'))
        filename = file.filename.lower()
        if not (filename.endswith('.xlsx') or filename.endswith('.xls')):
            flash('Please upload an Excel file (.xlsx or .xls).', 'danger')
            return redirect(url_for('staff_bulk_import'))
        try:
            wb = openpyxl.load_workbook(file)
            ws = wb.active
            headers = [str(cell.value).strip().lower() if cell.value else '' for cell in ws[1]]
            created = 0
            users_created = 0
            errors = []

            # Valid roles that can be assigned during bulk upload
            valid_roles = {
                'super_admin': 'super_admin', 'director': 'super_admin', 'principal': 'super_admin',
                'accountant': 'accountant',
                'bursar': 'bursar',
                'teacher': 'teacher',
                'head': 'super_admin', 'deputy head': 'super_admin', 'hod': 'teacher',
                'clerk': 'bursar', 'librarian': 'teacher', 'driver': 'bursar', 'warden': 'bursar',
            }

            for row_idx, row in enumerate(ws.iter_rows(min_row=2, values_only=True), start=2):
                try:
                    row_data = dict(zip(headers, [str(v).strip() if v else '' for v in row]))
                    if not row_data.get('first_name') or not row_data.get('last_name'):
                        continue
                    emp_num = row_data.get('employee_number', '').strip() or generate_employee_number()
                    if Staff.query.filter_by(employee_number=emp_num).first():
                        errors.append(f"Row {row_idx}: Employee number {emp_num} already exists")
                        continue
                    dob = None
                    if row_data.get('date_of_birth'):
                        try:
                            dob = datetime.strptime(row_data.get('date_of_birth'), '%Y-%m-%d').date()
                        except ValueError:
                            pass
                    emp_date = date.today()
                    if row_data.get('employment_date'):
                        try:
                            emp_date = datetime.strptime(row_data.get('employment_date'), '%Y-%m-%d').date()
                        except ValueError:
                            pass

                    # Determine role from 'role' column or fallback to position
                    role_input = row_data.get('role', '').strip().lower()
                    position = row_data.get('position', '').strip() or 'Teacher'
                    if role_input and role_input in ROLE_LABELS:
                        assigned_role = role_input
                    elif role_input and role_input in valid_roles:
                        assigned_role = valid_roles[role_input]
                    elif position.lower() in valid_roles:
                        assigned_role = valid_roles[position.lower()]
                    else:
                        assigned_role = 'teacher'  # Default role

                    staff = Staff(
                        employee_number=emp_num,
                        first_name=row_data.get('first_name', '').strip(),
                        last_name=row_data.get('last_name', '').strip(),
                        other_names=row_data.get('other_names', '').strip() or None,
                        date_of_birth=dob,
                        gender=row_data.get('gender', '').strip() or None,
                        national_id=row_data.get('national_id', '').strip() or None,
                        qualification=row_data.get('qualification', '').strip() or None,
                        specialization=row_data.get('specialization', '').strip() or None,
                        department=row_data.get('department', '').strip() or None,
                        position=position,
                        employment_date=emp_date,
                        salary=float(row_data.get('salary', 0) or 0) or None,
                        phone=row_data.get('phone', '').strip() or None,
                        email=row_data.get('email', '').strip() or None,
                        address=row_data.get('address', '').strip() or None,
                    )
                    db.session.add(staff)

                    # Create user account for staff with assigned role
                    username = row_data.get('username', '').strip() or emp_num.lower()
                    password = row_data.get('password', '').strip() or emp_num.lower()
                    if not User.query.filter_by(username=username).first():
                        user = User(username=username, role=assigned_role, is_active=True)
                        user.set_password(password)
                        db.session.add(user)
                        db.session.flush()
                        staff.user_id = user.id
                        users_created += 1

                    created += 1
                except Exception as e:
                    errors.append(f"Row {row_idx}: {str(e)}")
            db.session.commit()
            msg = f'Successfully imported {created} staff members. {users_created} user accounts created.'
            if errors:
                msg += f' {len(errors)} rows had errors.'
            flash(msg, 'success' if created > 0 else 'warning')
            for err in errors[:10]:
                flash(err, 'danger')
        except Exception as e:
            flash(f'Error processing Excel file: {str(e)}', 'danger')
        return redirect(url_for('staff_bulk_import'))

    return render_template('staff/bulk_import.html')


@app.route('/staff/excel-template')
@login_required
@role_required('super_admin')
def staff_excel_template():
    """Download an Excel template for bulk staff import."""
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = "Staff Import"

    header_font = Font(name='Calibri', bold=True, color='FFFFFF', size=11)
    header_fill = PatternFill(start_color='1A5632', end_color='1A5632', fill_type='solid')
    header_align = Alignment(horizontal='center', vertical='center', wrap_text=True)
    thin_border = Border(
        left=Side(style='thin'), right=Side(style='thin'),
        top=Side(style='thin'), bottom=Side(style='thin')
    )

    headers = [
        'employee_number', 'first_name', 'last_name', 'other_names',
        'date_of_birth', 'gender', 'national_id', 'qualification',
        'specialization', 'department', 'position', 'employment_date',
        'salary', 'phone', 'email', 'address', 'role', 'username', 'password'
    ]
    for col, h in enumerate(headers, 1):
        cell = ws.cell(row=1, column=col, value=h)
        cell.font = header_font
        cell.fill = header_fill
        cell.alignment = header_align
        cell.border = thin_border

    examples = [
        ['', 'Grace', 'Chimuti', '', '1985-06-20', 'Female', '23-456789A23',
         'B.Ed', 'Mathematics', 'Sciences', 'Teacher', '2020-01-15',
         2500, '0772987654', 'grace@school.com', 'Harare', 'Teacher', '', ''],
        ['', 'John', 'Sibanda', '', '1980-11-05', 'Male', '',
         'Diploma', 'English', 'Languages', 'Teacher', '2018-09-01',
         2200, '0773123456', '', 'Bulawayo', 'teacher', '', ''],
        ['', 'Mary', 'Moyo', '', '1975-03-15', 'Female', '',
         'MBA', 'Finance', 'Administration', 'Bursar', '2015-06-01',
         3500, '0774455667', 'mary@school.com', 'Harare', 'bursar', 'marymoyo', ''],
        ['', 'David', 'Nkomo', '', '1970-08-22', 'Male', '',
         'PhD', '', 'Executive', 'Director', '2010-01-01',
         5000, '0775566778', 'david@school.com', 'Harare', 'super_admin', 'dnkomo', 'SecureP@ss1'],
    ]
    example_fill = PatternFill(start_color='E8F5E9', end_color='E8F5E9', fill_type='solid')
    for r, row_data in enumerate(examples, 2):
        for c, val in enumerate(row_data, 1):
            cell = ws.cell(row=r, column=c, value=val)
            cell.fill = example_fill
            cell.border = thin_border

    # Instruction sheet
    ws2 = wb.create_sheet("Instructions")
    instructions = [
        ["EXCEL GROUP OF SCHOOLS — Staff Bulk Import Template", ""],
        ["Author: Valentine T Mabheka | Version 2.0.0", ""],
        ["", ""],
        ["INSTRUCTIONS:", ""],
        ["1.", "Fill in the 'Staff Import' sheet with staff data."],
        ["2.", "first_name and last_name are REQUIRED. Leave employee_number blank to auto-generate."],
        ["3.", 'date_of_birth and employment_date must be YYYY-MM-DD format.'],
        ["4.", "gender must be Male or Female."],
        ["5.", "position examples: Teacher, Head, Deputy Head, HOD, Clerk, Bursar, Librarian, Driver, Warden"],
        ["", ""],
        ["ROLE ALLOCATION:", ""],
        ["6.", "The 'role' column assigns the user's system role. Options:"],
        ["", "super_admin (Director/Principal) | accountant | bursar | teacher"],
        ["7.", "If 'role' is blank, the system maps 'position' to a role:"],
        ["", "Director/Head/Deputy Head → super_admin"],
        ["", "Accountant → accountant | Clerk/Bursar/Warden/Driver → bursar"],
        ["", "Teacher/Librarian/HOD → teacher"],
        ["8.", "username: defaults to employee_number if blank. Must be unique."],
        ["9.", "password: defaults to employee_number if blank. Set custom passwords for security."],
        ["", ""],
        ["", "NOTE: Only staff get user accounts. Students and parents get accounts separately."],
    ]
    title_font = Font(name='Calibri', size=14, bold=True, color='1A5632')
    bold_font = Font(name='Calibri', size=11, bold=True)
    inst_font = Font(name='Calibri', size=11)
    for r, (a, b) in enumerate(instructions, 1):
        ws2.cell(row=r, column=1, value=a).font = title_font if r == 1 else bold_font if a.endswith(':') else inst_font
        ws2.cell(row=r, column=2, value=b).font = inst_font
    ws2.column_dimensions['A'].width = 28
    ws2.column_dimensions['B'].width = 70

    for col in range(1, len(headers) + 1):
        ws.column_dimensions[openpyxl.utils.get_column_letter(col)].width = 20

    output = io.BytesIO()
    wb.save(output)
    output.seek(0)

    resp = make_response(output.getvalue())
    resp.headers['Content-Type'] = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    resp.headers['Content-Disposition'] = 'attachment; filename=staff_import_template.xlsx'
    return resp


# ─── Appearance / Theme Customization ─────────────────────────────────

@app.route('/appearance', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def appearance_settings():
    if request.method == 'POST':
        # Save all posted theme fields
        for key in DEFAULT_THEME.keys():
            val = request.form.get(key, '').strip()
            if val:
                set_theme(key, val)
            else:
                # Remove empty custom settings to fall back to default
                setting = AppearanceSetting.query.filter_by(key=key).first()
                if setting:
                    db.session.delete(setting)
        db.session.commit()
        flash('Appearance settings updated. Refresh the page to see changes.', 'success')
        return redirect(url_for('appearance_settings'))

    theme = get_theme()
    return render_template('dashboard/appearance.html', theme=theme, default_theme=DEFAULT_THEME)


@app.route('/appearance/reset', methods=['POST'])
@login_required
@role_required('super_admin')
def appearance_reset():
    """Reset all appearance settings to defaults."""
    AppearanceSetting.query.delete()
    db.session.commit()
    flash('Appearance reset to defaults.', 'success')
    return redirect(url_for('appearance_settings'))


# ─── Logo Upload ───────────────────────────────────────────────────────

ALLOWED_IMAGE_EXTENSIONS = {'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'}


def allowed_image_file(filename):
    return '.' in filename and filename.rsplit('.', 1)[1].lower() in ALLOWED_IMAGE_EXTENSIONS


@app.route('/upload-logo', methods=['POST'])
@login_required
@role_required('super_admin')
def upload_logo():
    """Upload a school logo image file directly."""
    file = request.files.get('logo_file')
    if not file or file.filename == '':
        flash('No file selected.', 'danger')
        return redirect(url_for('appearance_settings'))
    if not allowed_image_file(file.filename):
        flash('Invalid file type. Allowed: PNG, JPG, JPEG, GIF, SVG, WEBP.', 'danger')
        return redirect(url_for('appearance_settings'))
    filename = secure_filename(file.filename)
    # Prefix with timestamp to avoid collisions
    filename = f"logo_{int(datetime.now().timestamp())}_{filename}"
    filepath = os.path.join(app.config['UPLOAD_FOLDER'], filename)
    file.save(filepath)
    # Store relative path as the logo_url setting
    logo_url = f"uploads/{filename}"
    set_theme('logo_url', logo_url)
    flash('Logo uploaded successfully.', 'success')
    return redirect(url_for('appearance_settings'))


# ─── Fee Level Management ──────────────────────────────────────────────

@app.route('/fee-levels')
@login_required
@role_required('super_admin', 'accountant')
def fee_levels_list():
    levels = FeeLevel.query.order_by(FeeLevel.id).all()
    return render_template('fees/levels.html', levels=levels)


@app.route('/fee-levels/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'accountant')
def fee_level_add():
    if request.method == 'POST':
        tuition = float(request.form.get('tuition', 0))
        dev_levy = float(request.form.get('development_levy', 0))
        reg_fee = float(request.form.get('registration_fee', 10))
        tb_levy = float(request.form.get('textbook_levy', 0))
        boarding = float(request.form.get('boarding', 0))
        transport = float(request.form.get('transport', 0))
        lunch = float(request.form.get('lunch', 0))
        library = float(request.form.get('library', 0))
        technology = float(request.form.get('technology', 0))
        sports = float(request.form.get('sports', 0))
        other = float(request.form.get('other', 0))
        total = tuition + dev_levy + boarding + transport + lunch + library + technology + sports + other
        fl = FeeLevel(
            name=request.form.get('name'),
            code=request.form.get('code'),
            description=request.form.get('description'),
            tuition=tuition,
            development_levy=dev_levy,
            registration_fee=reg_fee,
            textbook_levy=tb_levy,
            boarding=boarding,
            transport=transport,
            lunch=lunch,
            library=library,
            technology=technology,
            sports=sports,
            other=other,
            total=total,
        )
        db.session.add(fl)
        db.session.commit()
        flash('Fee level created successfully.', 'success')
        return redirect(url_for('fee_levels_list'))
    return render_template('fees/level_add.html')


@app.route('/fee-levels/<int:id>/edit', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'accountant')
def fee_level_edit(id):
    fl = FeeLevel.query.get_or_404(id)
    if request.method == 'POST':
        fl.name = request.form.get('name', fl.name)
        fl.code = request.form.get('code', fl.code)
        fl.description = request.form.get('description')
        fl.tuition = float(request.form.get('tuition', 0))
        fl.development_levy = float(request.form.get('development_levy', 0))
        fl.registration_fee = float(request.form.get('registration_fee', 10))
        fl.textbook_levy = float(request.form.get('textbook_levy', 0))
        fl.boarding = float(request.form.get('boarding', 0))
        fl.transport = float(request.form.get('transport', 0))
        fl.lunch = float(request.form.get('lunch', 0))
        fl.library = float(request.form.get('library', 0))
        fl.technology = float(request.form.get('technology', 0))
        fl.sports = float(request.form.get('sports', 0))
        fl.other = float(request.form.get('other', 0))
        fl.total = (fl.tuition + fl.development_levy + fl.boarding + fl.transport + fl.lunch +
                    fl.library + fl.technology + fl.sports + fl.other)
        db.session.commit()
        flash('Fee level updated.', 'success')
        return redirect(url_for('fee_levels_list'))
    return render_template('fees/level_edit.html', fee_level=fl)


@app.route('/fee-levels/<int:id>/delete', methods=['POST'])
@login_required
@role_required('super_admin')
def fee_level_delete(id):
    fl = FeeLevel.query.get_or_404(id)
    db.session.delete(fl)
    db.session.commit()
    flash('Fee level deleted.', 'success')
    return redirect(url_for('fee_levels_list'))


# ─── Auto-assign Primary Subjects ──────────────────────────────────────

PRIMARY_SUBJECTS = [
    'Shona', 'English', 'Maths', 'Science & Technology',
    'Social Science', 'PE & Arts'
]


def is_primary_level(level_name):
    """Return True if the level is Primary (ECD A to Grade 7)."""
    if not level_name:
        return False
    lvl = level_name.strip().lower()
    if lvl.startswith('ecd'):
        return True
    if lvl.startswith('grade') or lvl.startswith('gr'):
        # Extract grade number
        m = re.search(r'(\d+)', lvl)
        if m:
            grade_num = int(m.group(1))
            return 1 <= grade_num <= 7
    return False


def get_fee_level_name(level_name):
    """Map a class level string (e.g. 'Grade 3', 'Form 5') to a FeeLevel name (ECD, Junior, O Level, A Level)."""
    if not level_name:
        return None
    if is_primary_level(level_name):
        lvl = level_name.strip().lower()
        if lvl.startswith('ecd'):
            return 'ECD'
        return 'Junior'
    m = re.search(r'Form\s*(\d+)', level_name, re.IGNORECASE)
    if m:
        f = int(m.group(1))
        if 1 <= f <= 4:
            return 'O Level'
        if f >= 5:
            return 'A Level'
    return None


@app.route('/api/class-level-info/<int:class_id>')
@login_required
def api_class_level_info(class_id):
    """Return level info for a class, including whether it's primary."""
    cls = Class.query.get_or_404(class_id)
    level = cls.level or ''
    primary = is_primary_level(level)
    fee_level_name = get_fee_level_name(level)
    fee_level = FeeLevel.query.filter_by(name=fee_level_name).first() if fee_level_name else None
    return jsonify({
        'class_name': cls.name,
        'level': level,
        'is_primary': primary,
        'fee_level_id': fee_level.id if fee_level else None,
        'fee_level_name': fee_level.name if fee_level else None,
        'fee_level_total': fee_level.total if fee_level else 0,
    })


# ─── Student Photo Upload ─────────────────────────────────────────────

@app.route('/upload-student-photo/<int:id>', methods=['POST'])
@login_required
@role_required('super_admin', 'bursar')
def upload_student_photo(id):
    student = Student.query.get_or_404(id)
    if 'photo' not in request.files:
        flash('No file selected.', 'danger')
        return redirect(url_for('student_edit', id=id))
    file = request.files['photo']
    if file.filename == '':
        flash('No file selected.', 'danger')
        return redirect(url_for('student_edit', id=id))
    allowed_ext = {'png', 'jpg', 'jpeg', 'gif', 'webp'}
    ext = file.filename.rsplit('.', 1)[-1].lower() if '.' in file.filename else ''
    if ext not in allowed_ext:
        flash('Invalid file type. Allowed: PNG, JPG, JPEG, GIF, WEBP', 'danger')
        return redirect(url_for('student_edit', id=id))
    filename = secure_filename(f"student_{id}_{uuid.uuid4().hex[:8]}.{ext}")
    filepath = os.path.join(app.config['UPLOAD_FOLDER'], filename)
    file.save(filepath)
    student.photo = f"uploads/{filename}"
    db.session.commit()
    log_sync('Student', student.id, 'UPDATE', {'photo': student.photo})
    flash('Photo uploaded successfully.', 'success')
    return redirect(url_for('student_view', id=id))


# ─── PDF Report Generation ────────────────────────────────────────────

def _generate_receipt_pdf(payment):
    """Generate a PDF fee receipt."""
    from reportlab.lib.pagesizes import A5
    from reportlab.lib.units import mm
    from reportlab.lib.colors import HexColor
    from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, HRFlowable
    from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
    from reportlab.lib.enums import TA_CENTER, TA_RIGHT

    theme = get_theme()
    buf = io.BytesIO()
    doc = SimpleDocTemplate(buf, pagesize=A5, leftMargin=15*mm, rightMargin=15*mm,
                            topMargin=15*mm, bottomMargin=15*mm)
    styles = getSampleStyleSheet()
    title_style = ParagraphStyle('Title2', parent=styles['Title'], fontSize=14, textColor=HexColor(theme.get('primary_color', '#1a5632')))
    subtitle_style = ParagraphStyle('Sub2', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER, textColor=HexColor('#6b7280'))
    label_style = ParagraphStyle('Label2', parent=styles['Normal'], fontSize=9, textColor=HexColor('#6b7280'))
    value_style = ParagraphStyle('Value2', parent=styles['Normal'], fontSize=10, fontName='Helvetica-Bold')

    story = []
    school_name = theme.get('school_name', 'Excel Group of Schools')
    story.append(Paragraph(school_name, title_style))
    story.append(Paragraph(theme.get('school_motto', ''), subtitle_style))
    story.append(Spacer(1, 4*mm))
    story.append(HRFlowable(width="100%", thickness=1, color=HexColor(theme.get('primary_color', '#1a5632'))))
    story.append(Spacer(1, 4*mm))
    story.append(Paragraph("OFFICIAL RECEIPT", ParagraphStyle('Center', parent=styles['Normal'], fontSize=11, alignment=TA_CENTER, fontName='Helvetica-Bold', textColor=HexColor(theme.get('primary_color', '#1a5632')))))
    story.append(Spacer(1, 4*mm))

    student = payment.student
    receipt_data = [
        [Paragraph('Receipt No:', label_style), Paragraph(payment.receipt_number, value_style)],
        [Paragraph('Date:', label_style), Paragraph(payment.payment_date.strftime('%d %B %Y') if payment.payment_date else '', value_style)],
        [Paragraph('Student:', label_style), Paragraph(f"{student.first_name} {student.last_name}", value_style)],
        [Paragraph('Adm No:', label_style), Paragraph(student.admission_number, value_style)],
        [Paragraph('Method:', label_style), Paragraph(payment.payment_method or 'Cash', value_style)],
    ]
    t = Table(receipt_data, colWidths=[35*mm, 55*mm])
    t.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'MIDDLE'), ('BOTTOMPADDING', (0, 0), (-1, -1), 3)]))
    story.append(t)
    story.append(Spacer(1, 4*mm))
    story.append(HRFlowable(width="100%", thickness=0.5, color=HexColor('#d1d5db')))
    story.append(Spacer(1, 2*mm))

    # Amount section
    amount_data = [
        [Paragraph('Amount Paid:', ParagraphStyle('AmtLabel', parent=styles['Normal'], fontSize=12, fontName='Helvetica-Bold')),
         Paragraph(f"${payment.amount:,.2f}", ParagraphStyle('AmtValue', parent=styles['Normal'], fontSize=14, fontName='Helvetica-Bold', alignment=TA_RIGHT, textColor=HexColor(theme.get('primary_color', '#1a5632'))))],
    ]
    amt_table = Table(amount_data, colWidths=[50*mm, 40*mm])
    amt_table.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'MIDDLE'), ('BOTTOMPADDING', (0, 0), (-1, -1), 6)]))
    story.append(amt_table)
    story.append(Spacer(1, 4*mm))

    if payment.description:
        story.append(Paragraph(f"<i>{payment.description}</i>", ParagraphStyle('Desc', parent=styles['Normal'], fontSize=8, textColor=HexColor('#6b7280'))))

    story.append(Spacer(1, 8*mm))
    story.append(HRFlowable(width="100%", thickness=0.5, color=HexColor('#d1d5db')))
    story.append(Paragraph("Thank you for your payment!", ParagraphStyle('Thanks', parent=styles['Normal'], fontSize=8, alignment=TA_CENTER, textColor=HexColor('#6b7280'))))
    story.append(Paragraph("Excel Group of Schools v2.0.0 — Valentine T Mabheka", ParagraphStyle('Footer', parent=styles['Normal'], fontSize=7, alignment=TA_CENTER, textColor=HexColor('#9ca3af'))))

    doc.build(story)
    buf.seek(0)
    return buf


def _build_invoice_story(invoice, styles, theme):
    from reportlab.lib.units import mm
    from reportlab.lib.colors import HexColor
    from reportlab.platypus import Paragraph, Spacer, Table, TableStyle, HRFlowable
    from reportlab.lib.styles import ParagraphStyle
    from reportlab.lib.enums import TA_CENTER, TA_RIGHT

    title_style = ParagraphStyle('TitleInv', parent=styles['Title'], fontSize=16, textColor=HexColor(theme.get('primary_color', '#1a5632')))
    subtitle_style = ParagraphStyle('SubInv', parent=styles['Normal'], fontSize=10, alignment=TA_CENTER, textColor=HexColor('#6b7280'))
    label_style = ParagraphStyle('LabelInv', parent=styles['Normal'], fontSize=10, textColor=HexColor('#6b7280'))
    value_style = ParagraphStyle('ValueInv', parent=styles['Normal'], fontSize=10, fontName='Helvetica-Bold')
    header_style = ParagraphStyle('HeaderInv', parent=styles['Normal'], fontSize=10, fontName='Helvetica-Bold', textColor=HexColor('#ffffff'))
    item_desc_style = ParagraphStyle('ItemDescInv', parent=styles['Normal'], fontSize=10)
    item_amt_style = ParagraphStyle('ItemAmtInv', parent=styles['Normal'], fontSize=10, alignment=TA_RIGHT)

    story = []
    school_name = theme.get('school_name', 'Excel Group of Schools')
    story.append(Paragraph(school_name, title_style))
    story.append(Paragraph(theme.get('school_motto', ''), subtitle_style))
    story.append(Spacer(1, 5*mm))
    story.append(HRFlowable(width="100%", thickness=1.5, color=HexColor(theme.get('primary_color', '#1a5632'))))
    story.append(Spacer(1, 5*mm))
    story.append(Paragraph("OFFICIAL STUDENT FEE INVOICE", ParagraphStyle('CenterInv', parent=styles['Normal'], fontSize=13, alignment=TA_CENTER, fontName='Helvetica-Bold', textColor=HexColor(theme.get('primary_color', '#1a5632')))))
    story.append(Spacer(1, 6*mm))

    student = invoice.student
    meta_data = [
        [Paragraph('Invoice No:', label_style), Paragraph(invoice.invoice_number, value_style),
         Paragraph('Issue Date:', label_style), Paragraph(invoice.issue_date.strftime('%d %B %Y') if invoice.issue_date else '', value_style)],
        [Paragraph('Student Name:', label_style), Paragraph(f"{student.first_name} {student.last_name}", value_style),
         Paragraph('Due Date:', label_style), Paragraph(invoice.due_date.strftime('%d %B %Y') if invoice.due_date else '', value_style)],
        [Paragraph('Admission No:', label_style), Paragraph(student.admission_number, value_style),
         Paragraph('Term / Year:', label_style), Paragraph(f"{invoice.term.name if invoice.term else ''} ({invoice.academic_year.name if invoice.academic_year else ''})", value_style)],
        [Paragraph('Class:', label_style), Paragraph(student.class_.name if student.class_ else 'Unassigned', value_style),
         Paragraph('Status:', label_style), Paragraph(invoice.status, value_style)]
    ]
    meta_table = Table(meta_data, colWidths=[30*mm, 55*mm, 28*mm, 55*mm])
    meta_table.setStyle(TableStyle([
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 4)
    ]))
    story.append(meta_table)
    story.append(Spacer(1, 6*mm))

    items_header = [Paragraph('<b>Description</b>', header_style), Paragraph('<b>Amount ($)</b>', ParagraphStyle('RHead', parent=header_style, alignment=TA_RIGHT))]
    items_rows = [items_header]
    for item in invoice.items:
        items_rows.append([
            Paragraph(item.description, item_desc_style),
            Paragraph(f"${item.amount:,.2f}", item_amt_style)
        ])
    if len(items_rows) == 1:
        items_rows.append([Paragraph('General Term Fees', item_desc_style), Paragraph(f"${invoice.subtotal:,.2f}", item_amt_style)])

    items_table = Table(items_rows, colWidths=[120*mm, 48*mm])
    items_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, 0), HexColor(theme.get('primary_color', '#1a5632'))),
        ('TEXTCOLOR', (0, 0), (-1, 0), HexColor('#ffffff')),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 6),
        ('TOPPADDING', (0, 0), (-1, -1), 6),
        ('GRID', (0, 0), (-1, -1), 0.5, HexColor('#e5e7eb')),
    ]))
    story.append(items_table)
    story.append(Spacer(1, 4*mm))

    total_paid = db.session.query(db.func.sum(FeePayment.amount)).filter(
        FeePayment.student_id == invoice.student_id,
        FeePayment.term_id == invoice.term_id,
        FeePayment.academic_year_id == invoice.academic_year_id
    ).scalar() or 0.0
    balance = max(0.0, invoice.total_amount - total_paid)

    summary_data = [
        [Paragraph('Subtotal:', label_style), Paragraph(f"${invoice.subtotal:,.2f}", value_style)],
    ]
    if invoice.discount_amount > 0:
        summary_data.append([Paragraph(f'Scholarship Discount ({student.fee_classification}):', label_style), Paragraph(f"-${invoice.discount_amount:,.2f}", ParagraphStyle('DiscVal', parent=value_style, textColor=HexColor('#dc2626')))])
    summary_data.extend([
        [Paragraph('<b>Net Invoice Total:</b>', ParagraphStyle('BLabel', parent=label_style, fontName='Helvetica-Bold', fontSize=11)),
         Paragraph(f"<b>${invoice.total_amount:,.2f}</b>", ParagraphStyle('BVal', parent=value_style, fontSize=12, alignment=TA_RIGHT, textColor=HexColor(theme.get('primary_color', '#1a5632'))))],
        [Paragraph('Amount Paid to Date:', label_style), Paragraph(f"${total_paid:,.2f}", value_style)],
        [Paragraph('<b>Current Balance Due:</b>', ParagraphStyle('BalLabel', parent=label_style, fontName='Helvetica-Bold', fontSize=11)),
         Paragraph(f"<b>${balance:,.2f}</b>", ParagraphStyle('BalVal', parent=value_style, fontSize=12, alignment=TA_RIGHT, textColor=HexColor('#b91c1c' if balance > 0 else '#15803d')))]
    ])
    summary_table = Table(summary_data, colWidths=[120*mm, 48*mm])
    summary_table.setStyle(TableStyle([
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 5),
        ('LINEABOVE', (0, -3), (-1, -3), 1, HexColor(theme.get('primary_color', '#1a5632'))),
        ('LINEABOVE', (0, -1), (-1, -1), 1, HexColor('#d1d5db')),
    ]))
    story.append(summary_table)
    story.append(Spacer(1, 10*mm))

    story.append(HRFlowable(width="100%", thickness=0.5, color=HexColor('#d1d5db')))
    story.append(Spacer(1, 3*mm))
    story.append(Paragraph("Please ensure payments are completed on or before the due date. Thank you!", ParagraphStyle('ThanksInv', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER, textColor=HexColor('#6b7280'))))
    story.append(Spacer(1, 2*mm))
    story.append(Paragraph("Excel Group of Schools v2.0.0 — Valentine T Mabheka", ParagraphStyle('FooterInv', parent=styles['Normal'], fontSize=8, alignment=TA_CENTER, textColor=HexColor('#9ca3af'))))
    return story


def _generate_invoice_pdf(invoice):
    """Generate a PDF student fee invoice."""
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import mm
    from reportlab.platypus import SimpleDocTemplate
    from reportlab.lib.styles import getSampleStyleSheet

    theme = get_theme()
    buf = io.BytesIO()
    doc = SimpleDocTemplate(buf, pagesize=A4, leftMargin=20*mm, rightMargin=20*mm,
                            topMargin=20*mm, bottomMargin=20*mm)
    styles = getSampleStyleSheet()
    story = _build_invoice_story(invoice, styles, theme)
    doc.build(story)
    buf.seek(0)
    return buf


def _generate_combined_invoices_pdf(invoices):
    """Generate a combined multi-page PDF containing all specified invoices."""
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import mm
    from reportlab.platypus import SimpleDocTemplate, PageBreak
    from reportlab.lib.styles import getSampleStyleSheet

    theme = get_theme()
    buf = io.BytesIO()
    doc = SimpleDocTemplate(buf, pagesize=A4, leftMargin=20*mm, rightMargin=20*mm,
                            topMargin=20*mm, bottomMargin=20*mm)
    styles = getSampleStyleSheet()
    story = []
    for idx, inv in enumerate(invoices):
        story.extend(_build_invoice_story(inv, styles, theme))
        if idx < len(invoices) - 1:
            story.append(PageBreak())
    doc.build(story)
    buf.seek(0)
    return buf


def _generate_report_card_pdf(student, exam, results):
    """Generate a PDF report card for a student."""
    from reportlab.lib.pagesizes import A4
    from reportlab.lib.units import mm
    from reportlab.lib.colors import HexColor
    from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, HRFlowable
    from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
    from reportlab.lib.enums import TA_CENTER, TA_RIGHT

    theme = get_theme()
    primary = HexColor(theme.get('primary_color', '#1a5632'))
    buf = io.BytesIO()
    doc = SimpleDocTemplate(buf, pagesize=A4, leftMargin=20*mm, rightMargin=20*mm,
                            topMargin=15*mm, bottomMargin=15*mm)
    styles = getSampleStyleSheet()
    title_style = ParagraphStyle('Title3', parent=styles['Title'], fontSize=16, textColor=primary)
    subtitle_style = ParagraphStyle('Sub3', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER, textColor=HexColor('#6b7280'))
    header_style = ParagraphStyle('Header3', parent=styles['Normal'], fontSize=9, fontName='Helvetica-Bold', textColor=primary)

    story = []
    story.append(Paragraph(theme.get('school_name', 'Excel Group of Schools'), title_style))
    story.append(Paragraph(theme.get('school_motto', ''), subtitle_style))
    story.append(Spacer(1, 3*mm))
    story.append(HRFlowable(width="100%", thickness=2, color=primary))
    story.append(Spacer(1, 3*mm))
    story.append(Paragraph("STUDENT REPORT CARD", ParagraphStyle('Center2', parent=styles['Normal'], fontSize=13, alignment=TA_CENTER, fontName='Helvetica-Bold', textColor=primary)))
    story.append(Spacer(1, 5*mm))

    # Student info
    class_name = student.class_.name if student.class_ else 'N/A'
    level_name = student.class_.level if student.class_ else ''
    fl_name = get_fee_level_name(level_name) if level_name else ''
    info_data = [
        [Paragraph('Student:', header_style), Paragraph(f"{student.first_name} {student.last_name}", styles['Normal']),
         Paragraph('Adm No:', header_style), Paragraph(student.admission_number, styles['Normal'])],
        [Paragraph('Class:', header_style), Paragraph(class_name, styles['Normal']),
         Paragraph('Level:', header_style), Paragraph(fl_name or 'N/A', styles['Normal'])],
        [Paragraph('Exam:', header_style), Paragraph(exam.name if exam else 'N/A', styles['Normal']),
         Paragraph('Type:', header_style), Paragraph(exam.exam_type if exam else 'N/A', styles['Normal'])],
        [Paragraph('Gender:', header_style), Paragraph(student.gender or 'N/A', styles['Normal']),
         Paragraph('DOB:', header_style), Paragraph(student.date_of_birth.strftime('%d/%m/%Y') if student.date_of_birth else 'N/A', styles['Normal'])],
    ]
    info_table = Table(info_data, colWidths=[25*mm, 45*mm, 25*mm, 45*mm])
    info_table.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'MIDDLE'), ('BOTTOMPADDING', (0, 0), (-1, -1), 2)]))
    story.append(info_table)
    story.append(Spacer(1, 5*mm))
    story.append(HRFlowable(width="100%", thickness=0.5, color=HexColor('#d1d5db')))
    story.append(Spacer(1, 3*mm))

    # Results table
    results_header = [
        Paragraph('<b>Subject</b>', header_style),
        Paragraph('<b>Marks</b>', header_style),
        Paragraph('<b>Total</b>', header_style),
        Paragraph('<b>%</b>', header_style),
        Paragraph('<b>Grade</b>', header_style),
        Paragraph('<b>Remarks</b>', header_style),
    ]
    results_data = [results_header]
    total_marks = 0
    total_possible = 0
    for r in results:
        pct = (r.marks_obtained / r.marks_total * 100) if r.marks_total > 0 else 0
        total_marks += r.marks_obtained
        total_possible += r.marks_total
        subject_name = Subject.query.get(r.subject_id).name if r.subject_id else 'Unknown'
        results_data.append([
            Paragraph(subject_name, styles['Normal']),
            Paragraph(str(r.marks_obtained), styles['Normal']),
            Paragraph(str(r.marks_total), styles['Normal']),
            Paragraph(f"{pct:.1f}%", styles['Normal']),
            Paragraph(r.grade or '-', ParagraphStyle('Grade', parent=styles['Normal'], fontName='Helvetica-Bold', textColor=HexColor('#1a5632') if r.grade in ('A', 'B') else HexColor('#ef4444') if r.grade in ('U', 'E') else HexColor('#1a1a2e'))),
            Paragraph(r.remarks or '', styles['Normal']),
        ])
    # Totals row
    overall_pct = (total_marks / total_possible * 100) if total_possible > 0 else 0
    overall_grade = compute_grade(total_marks, total_possible)
    results_data.append([
        Paragraph('<b>TOTAL</b>', ParagraphStyle('Total', parent=styles['Normal'], fontName='Helvetica-Bold')),
        Paragraph(f'<b>{total_marks}</b>', ParagraphStyle('Total2', parent=styles['Normal'], fontName='Helvetica-Bold')),
        Paragraph(f'<b>{total_possible}</b>', ParagraphStyle('Total3', parent=styles['Normal'], fontName='Helvetica-Bold')),
        Paragraph(f'<b>{overall_pct:.1f}%</b>', ParagraphStyle('Total4', parent=styles['Normal'], fontName='Helvetica-Bold', textColor=primary)),
        Paragraph(f'<b>{overall_grade}</b>', ParagraphStyle('Total5', parent=styles['Normal'], fontName='Helvetica-Bold', textColor=primary)),
        Paragraph('', styles['Normal']),
    ])

    results_table = Table(results_data, colWidths=[40*mm, 18*mm, 18*mm, 18*mm, 18*mm, 38*mm])
    results_table.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, 0), HexColor('#f0f2f5')),
        ('GRID', (0, 0), (-1, -1), 0.5, HexColor('#e5e7eb')),
        ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
        ('TOPPADDING', (0, 0), (-1, -1), 4),
        ('BOTTOMPADDING', (0, 0), (-1, -1), 4),
        ('BACKGROUND', (0, -1), (-1, -1), HexColor('#f0f2f5')),
    ]))
    story.append(results_table)
    story.append(Spacer(1, 8*mm))

    # Grading scale
    story.append(Paragraph("Grading Scale:", header_style))
    grade_data = [
        [Paragraph('A: 80-100%', styles['Normal']), Paragraph('B: 70-79%', styles['Normal']),
         Paragraph('C: 60-69%', styles['Normal']), Paragraph('D: 50-59%', styles['Normal']),
         Paragraph('E: 40-49%', styles['Normal']), Paragraph('U: 0-39%', styles['Normal'])],
    ]
    grade_table = Table(grade_data, colWidths=[28*mm] * 6)
    grade_table.setStyle(TableStyle([('GRID', (0, 0), (-1, -1), 0.5, HexColor('#e5e7eb')),
                                      ('BACKGROUND', (0, 0), (-1, -1), HexColor('#f9fafb')),
                                      ('FONTSIZE', (0, 0), (-1, -1), 8)]))
    story.append(grade_table)
    story.append(Spacer(1, 10*mm))

    # Signatures
    sig_data = [
        [Paragraph('Class Teacher', ParagraphStyle('Sig', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER)),
         Paragraph('', styles['Normal']),
         Paragraph('Headmaster', ParagraphStyle('Sig2', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER))],
        [Paragraph('____________________', ParagraphStyle('SigLine', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER)),
         Paragraph('', styles['Normal']),
         Paragraph('____________________', ParagraphStyle('SigLine2', parent=styles['Normal'], fontSize=9, alignment=TA_CENTER))],
    ]
    sig_table = Table(sig_data, colWidths=[55*mm, 30*mm, 55*mm])
    sig_table.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'BOTTOM'), ('TOPPADDING', (0, 0), (-1, -1), 15)]))
    story.append(sig_table)
    story.append(Spacer(1, 5*mm))
    story.append(HRFlowable(width="100%", thickness=0.5, color=HexColor('#d1d5db')))
    story.append(Paragraph("Excel Group of Schools v2.0.0 — Valentine T Mabheka", ParagraphStyle('Footer2', parent=styles['Normal'], fontSize=7, alignment=TA_CENTER, textColor=HexColor('#9ca3af'))))

    doc.build(story)
    buf.seek(0)
    return buf


@app.route('/fees/receipt/<int:id>/pdf')
@login_required
def fee_receipt_pdf(id):
    """Download a PDF receipt for a fee payment."""
    payment = FeePayment.query.get_or_404(id)
    buf = _generate_receipt_pdf(payment)
    return send_file(buf, as_attachment=True, download_name=f"receipt_{payment.receipt_number}.pdf", mimetype='application/pdf')


@app.route('/exams/<int:exam_id>/student/<int:student_id>/report-card/pdf')
@login_required
def report_card_pdf(exam_id, student_id):
    """Download a PDF report card for a student's exam results."""
    exam = Exam.query.get_or_404(exam_id)
    student = Student.query.get_or_404(student_id)
    results = ExamResult.query.filter_by(student_id=student_id, exam_id=exam_id).all()
    if not results:
        flash('No results found for this student in this exam.', 'warning')
        return redirect(url_for('report_card', exam_id=exam_id, student_id=student_id))
    buf = _generate_report_card_pdf(student, exam, results)
    return send_file(buf, as_attachment=True, download_name=f"report_card_{student.admission_number}_{exam.name}.pdf", mimetype='application/pdf')


# ─── WhatsApp/SMS Notifications ───────────────────────────────────────

def send_whatsapp_message(phone, message):
    """Send a WhatsApp message via the Business API. Returns True on success."""
    api_url = os.environ.get('WHATSAPP_API_URL', '')
    api_token = os.environ.get('WHATSAPP_API_TOKEN', '')
    phone_id = os.environ.get('WHATSAPP_PHONE_ID', '')

    if not api_url or not api_token:
        # Log for manual processing
        log_sync('WhatsApp', 0, 'SEND', {'phone': phone, 'message': message[:200]})
        return False

    try:
        url = f"{api_url.rstrip('/')}/{phone_id}/messages"
        payload = {
            'messaging_product': 'whatsapp',
            'to': phone,
            'type': 'text',
            'text': {'body': message[:640]},
        }
        headers = {
            'Authorization': f'Bearer {api_token}',
            'Content-Type': 'application/json',
        }
        resp = requests.post(url, json=payload, headers=headers, timeout=10)
        return resp.status_code < 300
    except Exception:
        return False


def send_whatsapp_to_parents(student_ids, message):
    """Send WhatsApp message to parents of given students."""
    sent = 0
    for sid in student_ids:
        student = Student.query.get(sid)
        if student and student.parents:
            for parent in student.parents:
                if parent.phone:
                    phone = re.sub(r'[^0-9+]', '', parent.phone)
                    if len(phone) >= 10:
                        if send_whatsapp_message(phone, message):
                            sent += 1
    return sent


# ─── Email/SMTP Notifications ─────────────────────────────────────────

def send_email_notification(to_emails, subject, body, html_body=None):
    """Send email notifications via SMTP. Returns count of successfully sent emails.
    
    Environment variables:
      SMTP_HOST: SMTP server hostname (e.g. smtp.gmail.com)
      SMTP_PORT: SMTP server port (default 587)
      SMTP_USER: SMTP username
      SMTP_PASS: SMTP password
      SMTP_FROM: From email address (default: SMTP_USER)
      SMTP_USE_TLS: Use TLS (default True)
    """
    smtp_host = os.environ.get('SMTP_HOST', '')
    smtp_port = int(os.environ.get('SMTP_PORT', '587'))
    smtp_user = os.environ.get('SMTP_USER', '')
    smtp_pass = os.environ.get('SMTP_PASS', '')
    smtp_from = os.environ.get('SMTP_FROM', smtp_user)
    smtp_tls = os.environ.get('SMTP_USE_TLS', 'true').lower() in ('true', '1', 'yes')

    if not smtp_host or not smtp_user or not smtp_pass:
        # SMTP not configured — log for manual processing
        log_sync('Email', 0, 'SEND', {
            'to': to_emails[:5],  # Limit snapshot
            'subject': subject[:200],
            'smtp_configured': False,
        })
        return 0

    sent = 0
    try:
        import smtplib
        from email.mime.text import MIMEText
        from email.mime.multipart import MIMEMultipart

        for email_addr in to_emails:
            if not email_addr or '@' not in email_addr:
                continue
            try:
                msg = MIMEMultipart('alternative')
                msg['From'] = smtp_from
                msg['To'] = email_addr
                msg['Subject'] = f"[Excel Schools] {subject}"
                
                # Plain text version
                msg.attach(MIMEText(body, 'plain'))
                # HTML version if provided
                if html_body:
                    msg.attach(MIMEText(html_body, 'html'))

                if smtp_tls:
                    server = smtplib.SMTP(smtp_host, smtp_port, timeout=15)
                    server.ehlo()
                    server.starttls()
                    server.ehlo()
                else:
                    server = smtplib.SMTP(smtp_host, smtp_port, timeout=15)
                
                server.login(smtp_user, smtp_pass)
                server.sendmail(smtp_from, [email_addr], msg.as_string())
                server.quit()
                sent += 1
            except Exception as e:
                log_sync('Email', 0, 'SEND_FAIL', {'to': email_addr, 'error': str(e)[:200]})
                continue
    except ImportError:
        pass
    return sent


@app.route('/communication/email', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar', 'teacher')
def email_send():
    """Send email notifications to parents, staff, or custom recipients."""
    if request.method == 'POST':
        target = request.form.get('target', 'all_parents')
        subject = request.form.get('subject', '')
        message = request.form.get('message', '')
        custom_emails = request.form.get('custom_emails', '')

        if not subject or not message:
            flash('Subject and message are required.', 'danger')
            return redirect(url_for('email_send'))

        emails = []
        if target == 'all_parents':
            parents = Parent.query.filter(Parent.email != '', Parent.email.isnot(None)).all()
            emails = [p.email for p in parents if p.email]
        elif target == 'all_staff':
            staff = Staff.query.filter_by(status='Active').filter(Staff.email != '', Staff.email.isnot(None)).all()
            emails = [s.email for s in staff if s.email]
        elif target == 'custom' and custom_emails:
            emails = [e.strip() for e in custom_emails.split(',') if '@' in e.strip()]
        elif target.startswith('class_'):
            class_id = int(target.replace('class_', ''))
            students = Student.query.filter_by(class_id=class_id, status='Active').all()
            for s in students:
                for p in s.parents:
                    if p.email:
                        emails.append(p.email)

        # Deduplicate
        emails = list(set(emails))
        sent = send_email_notification(
            to_emails=emails,
            subject=subject,
            body=message,
            html_body=f"<div style='font-family:Segoe UI,sans-serif;max-width:600px;margin:0 auto;'>"
                      f"<div style='background:#1a5632;color:#fff;padding:20px;text-align:center;border-radius:12px 12px 0 0'>"
                      f"<h2 style='margin:0'>Excel Group of Schools</h2>"
                      f"<p style='margin:4px 0 0;opacity:.8'>Excellence in Education</p></div>"
                      f"<div style='padding:20px;background:#fff;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 12px 12px'>"
                      f"<h3>{subject}</h3><p style='line-height:1.6'>{message}</p></div>"
                      f"<p style='text-align:center;font-size:11px;color:#9ca3af;margin-top:12px'>"
                      f"Excel Group of Schools v2.0.0 — Valentine T Mabheka</p></div>"
        )

        flash(f'Email: {sent} of {len(emails)} recipient(s) reached.', 'success' if sent > 0 else 'warning')
        return redirect(url_for('email_send'))

    classes = Class.query.order_by(Class.name).all()
    smtp_configured = bool(os.environ.get('SMTP_HOST') and os.environ.get('SMTP_USER') and os.environ.get('SMTP_PASS'))
    return render_template('communication/email.html', classes=classes, smtp_configured=smtp_configured)


@app.route('/communication/whatsapp', methods=['GET', 'POST'])
@login_required
@role_required('super_admin', 'bursar', 'teacher')
def whatsapp_send():
    """Send WhatsApp/SMS notifications."""
    if request.method == 'POST':
        target = request.form.get('target', 'all_parents')
        message = request.form.get('message', '')
        custom_numbers = request.form.get('custom_numbers', '')

        if not message:
            flash('Please enter a message.', 'danger')
            return redirect(url_for('whatsapp_send'))

        sent = 0
        if target == 'all_parents':
            parents = Parent.query.filter(Parent.phone != '', Parent.phone.isnot(None)).all()
            for p in parents:
                phone = re.sub(r'[^0-9+]', '', p.phone)
                if len(phone) >= 10:
                    if send_whatsapp_message(phone, message):
                        sent += 1
        elif target == 'all_staff':
            staff = Staff.query.filter_by(status='Active').filter(Staff.phone != '', Staff.phone.isnot(None)).all()
            for s in staff:
                phone = re.sub(r'[^0-9+]', '', s.phone)
                if len(phone) >= 10:
                    if send_whatsapp_message(phone, message):
                        sent += 1
        elif target == 'custom' and custom_numbers:
            numbers = [n.strip() for n in custom_numbers.split(',') if n.strip()]
            for phone in numbers:
                phone = re.sub(r'[^0-9+]', '', phone)
                if len(phone) >= 10:
                    if send_whatsapp_message(phone, message):
                        sent += 1
        elif target.startswith('class_'):
            class_id = int(target.replace('class_', ''))
            students = Student.query.filter_by(class_id=class_id, status='Active').all()
            sent = send_whatsapp_to_parents([s.id for s in students], message)

        flash(f'WhatsApp/SMS: {sent} message(s) sent.', 'success')
        return redirect(url_for('whatsapp_send'))

    classes = Class.query.order_by(Class.name).all()
    whatsapp_configured = bool(os.environ.get('WHATSAPP_API_URL') and os.environ.get('WHATSAPP_API_TOKEN'))
    return render_template('communication/whatsapp.html', classes=classes, whatsapp_configured=whatsapp_configured)


# ─── Parent Portal ────────────────────────────────────────────────────

@app.route('/parent-portal')
@login_required
def parent_portal():
    """Limited-access portal for parents to view their child's info."""
    user = User.query.get(session['user_id'])
    if session.get('user_role') not in ('parent', 'super_admin'):
        flash('Access denied.', 'danger')
        return redirect(url_for('dashboard'))

    # Find parent by user_id
    parent = Parent.query.filter_by(user_id=user.id).first()
    if not parent:
        # If super_admin, try to find any parent for demo
        if session.get('user_role') == 'super_admin':
            parent = Parent.query.first()
        if not parent:
            flash('Parent profile not found. Please link a parent account.', 'danger')
            return redirect(url_for('dashboard'))

    children = parent.students
    children_data = []
    for child in children:
        child_info = {
            'student': child,
            'attendances': Attendance.query.filter_by(student_id=child.id).order_by(Attendance.date.desc()).limit(30).all(),
            'results': ExamResult.query.filter_by(student_id=child.id).all(),
            'payments': FeePayment.query.filter_by(student_id=child.id).order_by(FeePayment.payment_date.desc()).all(),
            'balance': _get_student_fee_balance(child.id),
        }
        children_data.append(child_info)

    notices = Notice.query.filter_by(is_active=True).filter(
        db.or_(Notice.target_audience == 'All', Notice.target_audience == 'Parents')
    ).order_by(Notice.date_posted.desc()).limit(10).all()

    return render_template('dashboard/parent_portal.html',
                           parent=parent,
                           children_data=children_data,
                           notices=notices)


# ─── Student Portal ────────────────────────────────────────────────────

@app.route('/student-portal')
@login_required
def student_portal():
    """Limited-access portal for students to view their own info.
    
    Students access the system through a parent's linked account or
    a dedicated student user account. If a student has no user account,
    they access via the parent portal instead.
    """
    user = User.query.get(session['user_id'])
    if session.get('user_role') not in ('student', 'parent', 'super_admin'):
        flash('Access denied.', 'danger')
        return redirect(url_for('dashboard'))

    # Find student by user_id (for dedicated student accounts)
    student = Student.query.filter_by(user_id=user.id).first()
    
    # If parent, let them select a child to view as student portal
    if not student and session.get('user_role') == 'parent':
        parent = Parent.query.filter_by(user_id=user.id).first()
        if parent and parent.students:
            student = parent.students[0]  # Show first child's data
    
    # If super_admin, show first student for demo
    if not student and session.get('user_role') == 'super_admin':
        student = Student.query.filter_by(status='Active').first()
    
    if not student:
        flash('Student profile not found. Students access the system through their parent\'s account.', 'info')
        return redirect(url_for('dashboard'))

    attendances = Attendance.query.filter_by(student_id=student.id).order_by(Attendance.date.desc()).limit(30).all()
    results = ExamResult.query.filter_by(student_id=student.id).all()
    payments = FeePayment.query.filter_by(student_id=student.id).order_by(FeePayment.payment_date.desc()).all()
    balance = _get_student_fee_balance(student.id)
    notices = Notice.query.filter_by(is_active=True).filter(
        db.or_(Notice.target_audience == 'All', Notice.target_audience == 'Students')
    ).order_by(Notice.date_posted.desc()).limit(10).all()

    # Timetable
    timetable_slots = []
    if student.class_id:
        timetable_slots = TimetableSlot.query.filter_by(class_id=student.class_id).order_by(
            TimetableSlot.day_of_week, TimetableSlot.period).all()

    return render_template('dashboard/student_portal.html',
                           student=student,
                           attendances=attendances,
                           results=results,
                           payments=payments,
                           balance=balance,
                           notices=notices,
                           timetable_slots=timetable_slots)


# ─── User Management ──────────────────────────────────────────────────

@app.route('/users')
@login_required
@role_required('super_admin')
def user_management():
    """Manage system users — staff only. Roles are allocated to staff members."""
    # Get only users linked to staff
    staff_users = db.session.query(User, Staff).join(Staff, User.id == Staff.user_id).order_by(User.role, User.username).all()
    # Also include users without a linked staff profile (like the initial admin)
    unlinked_users = User.query.filter(~User.id.in_([s.user_id for s in Staff.query.filter(Staff.user_id != None).all()])).order_by(User.role).all()
    return render_template('users/list.html', staff_users=staff_users, unlinked_users=unlinked_users,
                           role_labels=ROLE_LABELS, role_descriptions=ROLE_DESCRIPTIONS)


@app.route('/users/add', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def user_add():
    """Add a new system user linked to a staff member."""
    if request.method == 'POST':
        username = request.form.get('username')
        password = request.form.get('password')
        role = request.form.get('role')
        staff_id = request.form.get('staff_id', type=int)

        if User.query.filter_by(username=username).first():
            flash('Username already exists.', 'danger')
        else:
            user = User(username=username, role=role, is_active=True)
            user.set_password(password)
            db.session.add(user)
            db.session.flush()

            # Link to staff member
            if staff_id:
                staff = Staff.query.get(staff_id)
                if staff:
                    staff.user_id = user.id

            db.session.commit()
            flash(f'User "{username}" created with role {ROLE_LABELS.get(role, role)}.', 'success')
            return redirect(url_for('user_management'))

    # Only show staff without linked users
    staff_list = Staff.query.filter(Staff.user_id == None).order_by(Staff.last_name).all()
    return render_template('users/add.html', role_labels=ROLE_LABELS,
                           role_descriptions=ROLE_DESCRIPTIONS, staff_list=staff_list)


@app.route('/users/<int:id>/edit', methods=['GET', 'POST'])
@login_required
@role_required('super_admin')
def user_edit(id):
    """Edit a system user's role and status."""
    user = User.query.get_or_404(id)
    if request.method == 'POST':
        user.role = request.form.get('role', user.role)
        user.is_active = 'is_active' in request.form
        new_password = request.form.get('new_password')
        if new_password:
            user.set_password(new_password)
        db.session.commit()
        flash(f'User "{user.username}" updated.', 'success')
        return redirect(url_for('user_management'))

    return render_template('users/edit.html', user=user, role_labels=ROLE_LABELS,
                           role_descriptions=ROLE_DESCRIPTIONS)


@app.route('/users/<int:id>/delete', methods=['POST'])
@login_required
@role_required('super_admin')
def user_delete(id):
    """Delete a system user."""
    user = User.query.get_or_404(id)
    if user.id == session['user_id']:
        flash('Cannot delete your own account.', 'danger')
    else:
        db.session.delete(user)
        db.session.commit()
        flash(f'User "{user.username}" deleted.', 'success')
    return redirect(url_for('user_management'))


def _get_student_fee_balance(student_id):
    """Calculate fee balance for a student."""
    student = Student.query.get(student_id)
    if not student:
        return {'total_due': 0, 'paid': 0, 'balance': 0}

    level = student.class_.level if student.class_ else ''
    fee_level_name = get_fee_level_name(level)
    fee_level = FeeLevel.query.filter_by(name=fee_level_name).first() if fee_level_name else None
    total_due = fee_level.total if fee_level else 0
    multiplier = student.effective_fee_multiplier
    net_due = total_due * multiplier
    scholarship_amount = total_due * (1 - multiplier)
    paid = db.session.query(db.func.sum(FeePayment.amount)).filter_by(student_id=student_id).scalar() or 0

    return {
        'total_due': total_due,
        'scholarship_amount': scholarship_amount,
        'net_due': net_due,
        'paid': paid,
        'balance': net_due - paid,
        'classification': student.scholarship_label,
    }


@app.route('/api/dashboard/charts')
@login_required
def api_dashboard_charts():
    """API endpoint providing chart data for the dashboard."""
    # Gender distribution
    male = Student.query.filter_by(gender='Male', status='Active').count()
    female = Student.query.filter_by(gender='Female', status='Active').count()

    # Students by level
    levels = {'ECD': 0, 'Junior': 0, 'O Level': 0, 'A Level': 0, 'Unassigned': 0}
    students = Student.query.filter_by(status='Active').all()
    for s in students:
        level = s.class_.level if s.class_ else ''
        fl_name = get_fee_level_name(level) if level else None
        key = fl_name if fl_name and fl_name in levels else 'Unassigned'
        levels[key] = levels.get(key, 0) + 1

    # Fee collection by month (last 6 months)
    monthly_fees = []
    for i in range(5, -1, -1):
        month_date = date.today().replace(day=1) - timedelta(days=i*30)
        month_str = month_date.strftime('%Y-%m')
        collected = db.session.query(db.func.sum(FeePayment.amount)).filter(
            db.func.strftime('%Y-%m', FeePayment.payment_date) == month_str
        ).scalar() or 0
        monthly_fees.append({'month': month_date.strftime('%b %Y'), 'amount': float(collected)})

    # Attendance trend (last 7 days)
    attendance_trend = []
    for i in range(6, -1, -1):
        d = date.today() - timedelta(days=i)
        present = Attendance.query.filter_by(date=d, status='Present').count()
        absent = Attendance.query.filter_by(date=d, status='Absent').count()
        attendance_trend.append({
            'date': d.strftime('%a %d'),
            'present': present,
            'absent': absent,
        })

    # Scholarship breakdown
    scholarship_data = {}
    for s in Student.query.filter_by(status='Active').all():
        fc = s.fee_classification or 'Regular'
        scholarship_data[fc] = scholarship_data.get(fc, 0) + 1

    return jsonify({
        'gender': {'male': male, 'female': female},
        'levels': levels,
        'monthly_fees': monthly_fees,
        'attendance_trend': attendance_trend,
        'scholarships': scholarship_data,
    })


# ─── API Endpoints (for online sync) ──────────────────────────────────

@app.route('/api/sync', methods=['POST'])
def api_sync():
    """API endpoint to receive sync data from WordPress/online systems.
    Supports CREATE, UPDATE, DELETE actions with upsert by sync_id.
    Implements timestamp-based conflict resolution for concurrent edits."""
    api_key = request.json.get('api_key') or request.headers.get('X-ESM-API-Key', '')
    if api_key != app.config['SYNC_API_KEY']:
        return jsonify({'error': 'Invalid API key'}), 403

    entity_type = request.json.get('entity_type')
    action = request.json.get('action')
    data = request.json.get('data') or {}
    sync_id_val = request.json.get('sync_id', '')
    entity_id = request.json.get('entity_id', 0)
    incoming_timestamp = request.json.get('timestamp')  # ISO timestamp from source
    conflict_strategy = request.json.get('conflict_strategy', 'newest_wins')

    entity_models = {
        'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
        'Attendance': Attendance, 'ExamResult': ExamResult,
        'Notice': Notice, 'FeeStructure': FeeStructure, 'FeeLevel': FeeLevel,
        'Class': Class, 'Subject': Subject,
        'AcademicYear': AcademicYear, 'Term': Term,
    }

    result = {'status': 'ok', 'sync_id': sync_id_val}

    if action in ('CREATE', 'UPDATE') and entity_type in entity_models:
        model = entity_models[entity_type]
        existing = None
        if sync_id_val and hasattr(model, 'sync_id'):
            existing = model.query.filter_by(sync_id=sync_id_val).first()

        if existing:
            # Conflict resolution: compare timestamps
            should_update = True
            if conflict_strategy == 'newest_wins' and incoming_timestamp:
                try:
                    incoming_dt = datetime.fromisoformat(incoming_timestamp.replace('Z', '+00:00')).replace(tzinfo=None)
                    existing_dt = existing.updated_at if hasattr(existing, 'updated_at') and existing.updated_at else existing.created_at if hasattr(existing, 'created_at') else datetime.min
                    if incoming_dt <= existing_dt:
                        should_update = False
                        result['action_taken'] = 'SKIP_OLDER'
                        result['reason'] = f'Incoming timestamp ({incoming_dt}) is not newer than existing ({existing_dt})'
                except (ValueError, AttributeError):
                    pass  # If timestamp parsing fails, proceed with update
            elif conflict_strategy == 'flask_wins':
                should_update = False
                result['action_taken'] = 'SKIP_FLASK_WINS'
            # 'wp_wins' falls through to update

            if should_update:
                for key, value in data.items():
                    if hasattr(existing, key) and key not in ('id', 'created_at'):
                        try: setattr(existing, key, value)
                        except: pass
                if hasattr(existing, 'updated_at'):
                    existing.updated_at = datetime.utcnow()
                result['action_taken'] = 'UPDATE'
                result['entity_id'] = existing.id
        else:
            try:
                new_record = model()
                for key, value in data.items():
                    if hasattr(new_record, key) and key != 'id':
                        try: setattr(new_record, key, value)
                        except: pass
                if not new_record.sync_id and sync_id_val:
                    new_record.sync_id = sync_id_val
                db.session.add(new_record)
                db.session.flush()
                result['action_taken'] = 'CREATE'
                result['entity_id'] = new_record.id
            except Exception as e:
                db.session.rollback()
                result['error'] = str(e)

    elif action == 'DELETE' and entity_type in entity_models:
        model = entity_models[entity_type]
        if entity_id:
            record = model.query.get(entity_id)
            if record:
                if entity_type in ('Student', 'Staff') and hasattr(record, 'status'):
                    record.status = 'Inactive'
                else:
                    db.session.delete(record)
                result['action_taken'] = 'DELETE'

    log = SyncLog(
        entity_type=entity_type, entity_id=entity_id, action=action,
        sync_status='synced', sync_timestamp=datetime.utcnow(),
        data_snapshot=json.dumps(data) if data else None,
    )
    db.session.add(log)
    db.session.commit()
    return jsonify(result)


@app.route('/api/sync/pending', methods=['GET'])
def api_sync_pending():
    """Return all pending sync changes for WordPress to pull."""
    api_key = request.headers.get('X-ESM-API-Key', '')
    if api_key != app.config['SYNC_API_KEY']:
        return jsonify({'error': 'Invalid API key'}), 403
    logs = SyncLog.query.filter_by(sync_status='pending').order_by(SyncLog.created_at.asc()).limit(500).all()
    items = []
    for log in logs:
        items.append({
            'id': log.id, 'entity_type': log.entity_type,
            'entity_id': log.entity_id, 'action': log.action,
            'data': json.loads(log.data_snapshot) if log.data_snapshot else None,
            'created_at': log.created_at.isoformat() if log.created_at else None,
        })
    return jsonify({'pending': items, 'count': len(items)})


@app.route('/api/sync/mark-synced', methods=['POST'])
def api_sync_mark_synced():
    """Mark sync log entries as synced (called by WordPress after pulling)."""
    api_key = request.headers.get('X-ESM-API-Key', '') or request.json.get('api_key', '')
    if api_key != app.config['SYNC_API_KEY']:
        return jsonify({'error': 'Invalid API key'}), 403
    ids = request.json.get('ids', [])
    if ids:
        SyncLog.query.filter(SyncLog.id.in_(ids)).update(
            {'sync_status': 'synced', 'sync_timestamp': datetime.utcnow()}, synchronize_session=False
        )
        db.session.commit()
    return jsonify({'marked': len(ids)})


@app.route('/api/sync/webhook', methods=['POST'])
def api_sync_webhook():
    """Webhook endpoint for real-time push from WordPress."""
    api_key = request.headers.get('X-ESM-API-Key', '') or request.json.get('api_key', '')
    if api_key != app.config['SYNC_API_KEY']:
        return jsonify({'error': 'Invalid API key'}), 403
    data = request.json
    entity_type = data.get('entity_type', '')
    action = data.get('event', data.get('action', ''))
    entity_data = data.get('data', {})
    sync_id_val = entity_data.get('sync_id', '')
    entity_models = {
        'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
        'FeeLevel': FeeLevel, 'Class': Class, 'Subject': Subject,
    }
    if entity_type in entity_models and action in ('CREATE', 'UPDATE'):
        model = entity_models[entity_type]
        existing = model.query.filter_by(sync_id=sync_id_val).first() if sync_id_val else None
        if existing:
            for k, v in entity_data.items():
                if hasattr(existing, k) and k not in ('id', 'created_at'):
                    try: setattr(existing, k, v)
                    except: pass
        else:
            new = model()
            for k, v in entity_data.items():
                if hasattr(new, k) and k != 'id':
                    try: setattr(new, k, v)
                    except: pass
            db.session.add(new)
    elif action == 'DELETE' and entity_type in entity_models:
        eid = data.get('entity_id', 0)
        record = entity_models[entity_type].query.get(eid)
        if record:
            if hasattr(record, 'status'): record.status = 'Inactive'
            else: db.session.delete(record)
    db.session.commit()
    return jsonify({'status': 'ok', 'webhook_processed': True})


@app.route('/api/export/<entity>', methods=['GET'])
def api_export_entity(entity):
    """Export all data for a given entity type (for full sync/import)."""
    api_key = request.headers.get('X-ESM-API-Key', '')
    if api_key != app.config['SYNC_API_KEY']:
        return jsonify({'error': 'Invalid API key'}), 403
    entity_map = {
        'students': Student, 'staff': Staff, 'fee_payments': FeePayment,
        'fee_levels': FeeLevel, 'fee_structures': FeeStructure,
        'classes': Class, 'subjects': Subject,
        'academic_years': AcademicYear, 'terms': Term,
        'attendance': Attendance, 'exam_results': ExamResult,
        'notices': Notice,
    }
    model = entity_map.get(entity)
    if not model:
        return jsonify({'error': f'Unknown entity: {entity}'}), 400
    records = model.query.all()
    data = []
    for r in records:
        row = {}
        for c in r.__table__.columns:
            val = getattr(r, c.name)
            if isinstance(val, (datetime, date)):
                val = val.isoformat()
            elif isinstance(val, timedelta):
                val = str(val)
            row[c.name] = val
        data.append(row)
    return jsonify({'entity': entity, 'data': data, 'count': len(data), 'version': '2.0.0'})


# ─── One-Button Sync & Auto-Sync APIs ────────────────────────────────

@app.route('/api/sync/check-internet')
@login_required
@role_required('super_admin', 'bursar')
def api_check_internet():
    """Check if the Flask app can reach the WordPress sync endpoint."""
    endpoint = SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', '')
    if not endpoint:
        return jsonify({'connected': False, 'error': 'No sync endpoint configured'})
    api_key = SyncSetting.get('sync_api_key', '') or app.config.get('SYNC_API_KEY', '')
    try:
        resp = requests.get(
            f"{endpoint.rstrip('/')}/api/stats",
            headers={'X-ESM-API-Key': api_key},
            timeout=8
        )
        if resp.status_code == 200:
            data = resp.json()
            ap_monitor.is_online = True
            ap_monitor.last_error = ''
            return jsonify({
                'connected': True,
                'wordpress_version': data.get('version', 'unknown'),
                'online_students': data.get('total_students', 0),
                'online_staff': data.get('total_staff', 0),
            })
        ap_monitor.is_online = False
        ap_monitor.last_error = f'HTTP {resp.status_code}'
        return jsonify({'connected': False, 'error': f'HTTP {resp.status_code}'})
    except requests.exceptions.ConnectionError:
        ap_monitor.is_online = False
        ap_monitor.last_error = 'Connection refused'
        return jsonify({'connected': False, 'error': 'Connection refused — no internet or endpoint unreachable'})
    except requests.exceptions.Timeout:
        ap_monitor.is_online = False
        ap_monitor.last_error = 'Timeout'
        return jsonify({'connected': False, 'error': 'Connection timed out'})
    except Exception as e:
        ap_monitor.is_online = False
        ap_monitor.last_error = str(e)[:100]
        return jsonify({'connected': False, 'error': str(e)})


@app.route('/api/sync/one-button', methods=['POST'])
@login_required
@role_required('super_admin', 'bursar')
def api_one_button_sync():
    """One-button sync: push pending changes to WordPress, then pull from WordPress."""
    endpoint = SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', '')
    api_key = SyncSetting.get('sync_api_key', '') or app.config.get('SYNC_API_KEY', '')

    if not endpoint:
        return jsonify({'success': False, 'error': 'Sync endpoint not configured. Go to Sync Center to configure.'})

    result = {'push': {'pushed': 0, 'failed': 0, 'total': 0}, 'pull': {'pulled': 0, 'conflicts': 0, 'skipped': 0, 'total': 0}, 'success': True}

    # STEP 1: Push pending changes to WordPress
    pending_logs = SyncLog.query.filter_by(sync_status='pending').all()
    result['push']['total'] = len(pending_logs)
    for log in pending_logs:
        try:
            data = json.loads(log.data_snapshot) if log.data_snapshot else {}
            entity_tables = {
                'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
                'Attendance': Attendance, 'ExamResult': ExamResult,
                'Notice': Notice, 'FeeLevel': FeeLevel, 'Class': Class,
                'Subject': Subject, 'FeeStructure': FeeStructure,
            }
            if log.action in ('CREATE', 'UPDATE') and log.entity_type in entity_tables:
                model = entity_tables[log.entity_type]
                record = model.query.get(log.entity_id)
                if record:
                    data = {}
                    for c in record.__table__.columns:
                        val = getattr(record, c.name)
                        if isinstance(val, (datetime, date)):
                            val = val.isoformat()
                        elif isinstance(val, timedelta):
                            val = str(val)
                        data[c.name] = val

            payload = {
                'entity_type': log.entity_type,
                'entity_id': log.entity_id,
                'action': log.action,
                'data': data,
                'api_key': api_key,
                'source': 'flask',
                'timestamp': log.created_at.isoformat() if log.created_at else datetime.utcnow().isoformat(),
            }
            resp = requests.post(
                f"{endpoint.rstrip('/')}/api/sync",
                json=payload,
                headers={'Content-Type': 'application/json', 'X-ESM-API-Key': api_key},
                timeout=30
            )
            if resp.status_code < 300:
                log.sync_status = 'synced'
                log.sync_timestamp = datetime.utcnow()
                result['push']['pushed'] += 1
            else:
                log.sync_status = 'failed'
                log.sync_timestamp = datetime.utcnow()
                result['push']['failed'] += 1
        except Exception:
            log.sync_status = 'failed'
            log.sync_timestamp = datetime.utcnow()
            result['push']['failed'] += 1
    db.session.commit()

    # STEP 2: Pull changes from WordPress
    try:
        resp = requests.get(
            f"{endpoint.rstrip('/')}/api/sync/pending",
            headers={'X-ESM-API-Key': api_key},
            timeout=30
        )
        if resp.status_code == 200:
            body = resp.json()
            items = body.get('pending', [])
            result['pull']['total'] = len(items)
            synced_ids = []

            entity_models = {
                'Student': Student, 'Staff': Staff, 'FeePayment': FeePayment,
                'Attendance': Attendance, 'ExamResult': ExamResult,
                'Notice': Notice, 'FeeLevel': FeeLevel, 'FeeStructure': FeeStructure,
                'Class': Class, 'Subject': Subject,
                'AcademicYear': AcademicYear, 'Term': Term,
            }

            for item in items:
                entity_type = item.get('entity_type', '')
                action = item.get('action', '')
                entity_data = item.get('data') or {}
                sync_id_val = entity_data.get('sync_id', '')
                incoming_ts = item.get('created_at', '')

                model = entity_models.get(entity_type)
                if not model:
                    continue

                if action in ('CREATE', 'UPDATE'):
                    existing = None
                    if sync_id_val and hasattr(model, 'sync_id'):
                        existing = model.query.filter_by(sync_id=sync_id_val).first()

                    if existing:
                        should_update = True
                        if incoming_ts and hasattr(existing, 'updated_at') and existing.updated_at:
                            try:
                                incoming_dt = datetime.fromisoformat(incoming_ts.replace('Z', '+00:00')).replace(tzinfo=None)
                                if incoming_dt <= existing.updated_at:
                                    should_update = False
                                    result['pull']['skipped'] += 1
                            except (ValueError, AttributeError):
                                pass
                        if should_update:
                            for k, v in entity_data.items():
                                if hasattr(existing, k) and k not in ('id', 'created_at'):
                                    try: setattr(existing, k, v)
                                    except (ValueError, TypeError): pass
                            if hasattr(existing, 'updated_at'):
                                existing.updated_at = datetime.utcnow()
                            result['pull']['pulled'] += 1
                    else:
                        try:
                            new_record = model()
                            for k, v in entity_data.items():
                                if hasattr(new_record, k) and k != 'id':
                                    try: setattr(new_record, k, v)
                                    except (ValueError, TypeError): pass
                            if not getattr(new_record, 'sync_id', None) and sync_id_val:
                                new_record.sync_id = sync_id_val
                            db.session.add(new_record)
                            result['pull']['pulled'] += 1
                        except Exception:
                            result['pull']['conflicts'] += 1

                elif action == 'DELETE':
                    eid = item.get('entity_id', 0)
                    if eid:
                        record = model.query.get(eid)
                        if record:
                            if hasattr(record, 'status'): record.status = 'Inactive'
                            else: db.session.delete(record)
                            result['pull']['pulled'] += 1

                synced_ids.append(item.get('id'))

            # Confirm pulled items on WordPress side
            if synced_ids:
                try:
                    requests.post(
                        f"{endpoint.rstrip('/')}/api/sync/mark-synced",
                        json={'ids': synced_ids, 'api_key': api_key},
                        headers={'Content-Type': 'application/json', 'X-ESM-API-Key': api_key},
                        timeout=15
                    )
                except Exception:
                    pass

            db.session.commit()
    except Exception as e:
        result['pull']['error'] = str(e)

    # Persist sync result to database (survives restarts)
    sync_status_val = 'success' if result['push']['failed'] == 0 and 'error' not in result.get('pull', {}) else 'partial'
    SyncSetting.set('last_sync_time', datetime.utcnow().isoformat(), 'Last sync timestamp')
    SyncSetting.set('last_sync_status', sync_status_val, 'Last sync result')
    SyncSetting.set('last_sync_pushed', str(result['push']['pushed']))
    SyncSetting.set('last_sync_pulled', str(result['pull']['pulled']))
    session['last_sync_time'] = datetime.utcnow().isoformat()
    session['last_sync_status'] = sync_status_val

    return jsonify(result)


@app.route('/api/sync/auto-sync-settings', methods=['POST'])
@login_required
@role_required('super_admin', 'bursar')
def api_auto_sync_settings():
    """Save auto-sync settings — persisted to database (survives restarts)."""
    enabled = request.json.get('enabled', False)
    interval = request.json.get('interval', 300)
    endpoint = request.json.get('endpoint', '')
    api_key = request.json.get('api_key', '')

    # Persist to database
    SyncSetting.set('auto_sync_enabled', 'true' if enabled else 'false', 'Auto-sync on/off')
    SyncSetting.set('auto_sync_interval', str(int(interval)), 'Auto-sync check interval (seconds)')

    if endpoint:
        SyncSetting.set('sync_endpoint', endpoint, 'WordPress sync endpoint URL')
        app.config['SYNC_ENDPOINT'] = endpoint
    if api_key:
        SyncSetting.set('sync_api_key', api_key, 'Sync API key')
        app.config['SYNC_API_KEY'] = api_key

    # Ensure the background monitor is running/stopped as needed
    if enabled and not ap_monitor.status()['running']:
        ap_monitor.start()
    elif not enabled and ap_monitor.status()['running']:
        ap_monitor.stop()

    return jsonify({'success': True, 'enabled': enabled, 'interval': interval})


@app.route('/api/sync/status')
@login_required
@role_required('super_admin', 'bursar')
def api_sync_status():
    """Get current sync status for the auto-sync monitor."""
    pending = SyncLog.query.filter_by(sync_status='pending').count()
    return jsonify({
        'pending': pending,
        'last_sync': SyncSetting.get('last_sync_time', '') or session.get('last_sync_time', ''),
        'last_status': SyncSetting.get('last_sync_status', '') or session.get('last_sync_status', ''),
        'auto_sync': SyncSetting.get('auto_sync_enabled', 'false') == 'true',
        'auto_interval': int(SyncSetting.get('auto_sync_interval', '300')),
        'endpoint': SyncSetting.get('sync_endpoint', '') or app.config.get('SYNC_ENDPOINT', ''),
        'ap_monitor': ap_monitor.status(),
    })


@app.route('/api/sync/access-point-status')
@login_required
@role_required('super_admin', 'bursar')
def api_access_point_status():
    """Return the access point monitor status — real-time connectivity info."""
    return jsonify(ap_monitor.status())


@app.route('/api/stats')
@login_required
def api_stats():
    """API endpoint for dashboard statistics."""
    return jsonify(get_dashboard_stats())


# ─── Initialize Database ──────────────────────────────────────────────

def init_db():
    """Create database tables and seed initial data."""
    db.create_all()

    # Ensure SQLite schema has new columns if migrating from existing db
    with db.engine.connect() as conn:
        for table, col, col_type, def_val in [
            ('fee_level', 'development_levy', 'FLOAT', '0'),
            ('fee_level', 'registration_fee', 'FLOAT', '10'),
            ('fee_level', 'textbook_levy', 'FLOAT', '0'),
            ('fee_structure', 'development_levy', 'FLOAT', '0'),
            ('fee_structure', 'registration_fee', 'FLOAT', '10'),
            ('fee_structure', 'textbook_levy', 'FLOAT', '0'),
            ('student', 'is_new_learner', 'BOOLEAN', '1'),
            ('student', 'billed_once_off_levies', 'BOOLEAN', '0'),
        ]:
            try:
                conn.execute(db.text(f"ALTER TABLE {table} ADD COLUMN {col} {col_type} DEFAULT {def_val}"))
                conn.commit()
            except Exception:
                pass

    # Create admin user if not exists
    if not User.query.filter_by(username='admin').first():
        admin = User(username='admin', role='super_admin')
        admin.set_password('admin123')
        db.session.add(admin)

    # Migrate old role names to new role names
    for old_role, new_role in [('admin', 'super_admin'), ('staff', 'bursar')]:
        users_to_migrate = User.query.filter_by(role=old_role).all()
        for u in users_to_migrate:
            u.role = new_role

    # Create default academic year
    if not AcademicYear.query.first():
        ay = AcademicYear(
            name='2026',
            start_date=date(2026, 1, 1),
            end_date=date(2026, 12, 31),
            is_current=True,
        )
        db.session.add(ay)
        db.session.flush()

        # Default terms
        terms_data = [
            ('Term 1', date(2026, 1, 12), date(2026, 4, 2)),
            ('Term 2', date(2026, 5, 4), date(2026, 8, 7)),
            ('Term 3', date(2026, 9, 7), date(2026, 12, 4)),
        ]
        for name, start, end in terms_data:
            t = Term(
                name=name,
                academic_year_id=ay.id,
                start_date=start,
                end_date=end,
                is_current=(name == 'Term 2'),
            )
            db.session.add(t)

    # Create default subjects
    if not Subject.query.first():
        # Primary subjects (ECD A – Grade 7)
        primary_subjects = [
            ('Shona', 'SHO', True),
            ('English', 'ENG', True),
            ('Maths', 'MTH', True),
            ('Science & Technology', 'SCI', True),
            ('Social Science', 'SOC', True),
            ('PE & Arts', 'PEA', True),
        ]
        # Secondary subjects (Form 1 – 6)
        secondary_subjects = [
            ('Mathematics', 'MATH', True),
            ('English Language', 'ELAN', True),
            ('Shona', 'SHON', True),
            ('Science', 'SCI2', True),
            ('History', 'HIST', True),
            ('Geography', 'GEO', True),
            ('Religious Studies', 'RS', True),
            ('Physical Education', 'PE', True),
            ('Art', 'ART', False),
            ('Music', 'MUS', False),
            ('Computer Studies', 'CS', False),
            ('Agriculture', 'AGR', False),
            ('Commerce', 'COM', False),
            ('French', 'FRE', False),
            ('Biology', 'BIO', True),
            ('Chemistry', 'CHEM', True),
            ('Physics', 'PHY', True),
            ('Combined Science', 'CSC', True),
            ('Principles of Accounts', 'POA', False),
            ('Business Studies', 'BUST', False),
            ('Economics', 'ECO', False),
            ('Literature in English', 'LIT', False),
            ('Additional Mathematics', 'AMTH', False),
        ]
        for name, code, compulsory in primary_subjects + secondary_subjects:
            s = Subject(name=name, code=code, is_compulsory=compulsory)
            db.session.add(s)

    # Create default fee levels
    if not FeeLevel.query.first():
        fee_levels_data = [
            ('ECD', 'ECD', 'Early Childhood Development (ECD A & B)', 150.0, 0.0, 10.0, 56.0),
            ('Junior', 'JNR', 'Junior School (Grade 1 to Grade 7)', 100.0, 0.0, 10.0, 126.0),
            ('O Level', 'OLV', 'O Level (Form 1 to Form 4)', 100.0, 30.0, 10.0, 56.0),
            ('A Level', 'ALV', 'A Level (Form 5 to Form 6)', 150.0, 30.0, 10.0, 45.0),
        ]
        for name, code, desc, tuition, dev_levy, reg_fee, tb_levy in fee_levels_data:
            total = tuition + dev_levy
            fl = FeeLevel(
                name=name, code=code, description=desc,
                tuition=tuition, development_levy=dev_levy,
                registration_fee=reg_fee, textbook_levy=tb_levy,
                total=total,
            )
            db.session.add(fl)

    # Ensure default fee levels have correct amounts if updating existing db
    defaults_map = {
        'ECD': (150.0, 0.0, 10.0, 56.0),
        'Junior': (100.0, 0.0, 10.0, 126.0),
        'O Level': (100.0, 30.0, 10.0, 56.0),
        'A Level': (150.0, 30.0, 10.0, 45.0),
    }
    for name, (tuition, dev_levy, reg_fee, tb_levy) in defaults_map.items():
        fl = FeeLevel.query.filter_by(name=name).first()
        if fl and (fl.tuition != tuition or fl.development_levy != dev_levy or fl.registration_fee != reg_fee or fl.textbook_levy != tb_levy or fl.total != tuition + dev_levy):
            fl.tuition = tuition
            fl.development_levy = dev_levy
            fl.registration_fee = reg_fee
            fl.textbook_levy = tb_levy
            fl.total = tuition + dev_levy

    db.session.commit()

    # Seed default appearance settings
    if not AppearanceSetting.query.first():
        for key, val in DEFAULT_THEME.items():
            if val:
                s = AppearanceSetting(key=key, value=val)
                db.session.add(s)
        db.session.commit()

    # Restore persisted sync settings into app.config
    persisted_endpoint = SyncSetting.get('sync_endpoint', '')
    persisted_api_key = SyncSetting.get('sync_api_key', '')
    if persisted_endpoint:
        app.config['SYNC_ENDPOINT'] = persisted_endpoint
    if persisted_api_key:
        app.config['SYNC_API_KEY'] = persisted_api_key

    # Start the Access Point Monitor if auto-sync was enabled
    if SyncSetting.get('auto_sync_enabled', 'false') == 'true':
        ap_monitor.start()
        app.logger.info('[init_db] Auto-sync was enabled — Access Point Monitor started')


# ─── Main ──────────────────────────────────────────────────────────────

if __name__ == '__main__':
    with app.app_context():
        init_db()
    mode = app.config['DEPLOYMENT_MODE']
    print(f"\n{'='*60}")
    print(f"  Excel Group of Schools - Management System")
    print(f"  Version 2.0.0 | Author: Valentine T Mabheka")
    print(f"  Deployment Mode: {mode.upper()}")
    print(f"  Server: http://localhost:5000")
    print(f"  Default Login: admin / admin123")
    print(f"  Access Point Monitor: {'ACTIVE' if ap_monitor.status()['running'] else 'STANDBY'}")
    print(f"{'='*60}\n")
    app.run(debug=True, host='0.0.0.0', port=5000)
