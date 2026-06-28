; ================================================================
; Excel Group of Schools - Windows Installer (Inno Setup)
; ================================================================
; This script creates a professional Windows installer (.exe)
;
; Prerequisites:
;   - Inno Setup (https://jrsoftware.org/isinfo.php)
;   - Run build.bat first to create the executables
;
; Usage:
;   - Open this file in Inno Setup Compiler
;   - Click Build > Compile
; ================================================================

#define AppName "Excel Group of Schools"
#define AppVersion "1.0.0"
#define AppPublisher "Excel Group of Schools"
#define AppURL "https://www.excelschools.co.zw"
#define AppExeName "ExcelSchools.exe"

[Setup]
AppId={{A1B2C3D4-E5F6-7890-ABCD-EF1234567890}
AppName={#AppName}
AppVersion={#AppVersion}
AppPublisher={#AppPublisher}
AppPublisherURL={#AppURL}
AppSupportURL={#AppURL}
AppUpdatesURL={#AppURL}
DefaultDirName={autopf}\Excel Schools
DefaultGroupName={#AppName}
AllowNoIcons=yes
OutputDir=installer_output
OutputBaseFilename=ExcelSchools-Setup-{#AppVersion}
SetupIconFile=static\images\logo.ico
Compression=lzma2/ultra64
SolidCompression=yes
WizardStyle=modern
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"; Flags: unchecked
Name: "startmenuicon"; Description: "Create Start Menu shortcut"; GroupDescription: "{cm:AdditionalIcons}"

[Files]
; Copy the entire dist/ExcelSchools directory
Source: "dist\ExcelSchools\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs
; Copy portable executable if exists
Source: "dist\ExcelSchools-portable.exe"; DestDir: "{app}"; Flags: ignoreversion skipifsourcedoesntexist
; Copy documentation
Source: "README.md"; DestDir: "{app}"; Flags: ignoreversion
Source: "config.py"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{group}\{#AppName}"; Filename: "{app}\{#AppExeName}"
Name: "{group}\Open in Browser"; Filename: "http://localhost:5000"
Name: "{group}\{cm:UninstallProgram,{#AppName}}"; Filename: "{uninstallexe}"
Name: "{autodesktop}\{#AppName}"; Filename: "{app}\{#AppExeName}"; Tasks: desktopicon

[Run]
Filename: "{app}\{#AppExeName}"; Description: "{cm:LaunchProgram,{#AppName}}"; Flags: nowait postinstall skipifsilent

[Code]
procedure CurAfterInstall();
var
  ResultCode: Integer;
begin
  // Open browser after installation
  Exec('cmd', '/c start http://localhost:5000', '', SW_HIDE, ewNoWait, ResultCode);
end;
