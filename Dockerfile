FROM python:3.11-slim

WORKDIR /app

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt gunicorn

COPY . .

# Create uploads directory
RUN mkdir -p static/uploads

# Expose port
EXPOSE 5000

# Set default environment variables
ENV DEPLOYMENT_MODE=offline
ENV SECRET_KEY=excel-schools-secret-key-2024

# Initialize database and run
CMD ["sh", "-c", "python -c \"from app import app, init_db; app.app_context().push(); init_db()\" && gunicorn --bind 0.0.0.0:5000 --workers 4 app:app"]
