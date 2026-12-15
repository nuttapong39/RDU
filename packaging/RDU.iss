; Inno Setup 6 script for the RDU Dashboard Windows installer (ADR 0005).
; Built by packaging\build-package.ps1:  ISCC /DAppVersion=1.0.0 /DStageDir=...\dist\stage\RDU /DOutDir=...\dist RDU.iss
#ifndef AppVersion
  #error AppVersion is required
#endif
#ifndef StageDir
  #error StageDir is required
#endif
#ifndef OutDir
  #define OutDir "."
#endif

[Setup]
AppId={{F4CD0A7A-D2E1-43A6-B46A-9D32FDB0CF1C}
AppName=RDU Dashboard
AppVersion={#AppVersion}
AppPublisher=RDU Dashboard (Nan Province hospitals)
DefaultDirName={autopf}\RDU Dashboard
DisableDirPage=auto
DefaultGroupName=RDU Dashboard
DisableProgramGroupPage=yes
PrivilegesRequired=admin
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
OutputDir={#OutDir}
OutputBaseFilename=RDU-Setup-{#AppVersion}
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
UninstallDisplayName=RDU Dashboard
SetupLogging=yes
; The installer is not code-signed in the pilot (docs/plans/installable-package.md): Windows SmartScreen will warn.

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Files]
Source: "{#StageDir}\*"; DestDir: "{app}"; Flags: recursesubdirs createallsubdirs ignoreversion

[Icons]
Name: "{autoprograms}\RDU Dashboard (open in browser)"; Filename: "{code:SiteUrl}"
Name: "{autoprograms}\RDU Dashboard (command prompt)"; Filename: "{cmd}"; Parameters: "/k cd /d ""{app}"" && echo Type: rdu rdu:setup-code"; WorkingDir: "{app}"

[Run]
Filename: "{code:SiteUrl}/setup"; Description: "Open the setup wizard in the browser"; Flags: postinstall shellexec skipifsilent; Check: IsFirstInstall

[UninstallRun]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{app}\runtime\pre-uninstall.ps1"" -InstallDir ""{app}"""; Flags: runhidden waituntilterminated; RunOnceId: "RduRemoveService"

[UninstallDelete]
; Program folder only (files PHP/WinSW created after install). The data folder under ProgramData is never touched.
Type: filesandordirs; Name: "{app}"

[Code]
var
  PortPage: TInputQueryWizardPage;
  InstalledOk: Boolean;
  FreshInstall: Boolean;   { decided before any file is written: is there a .env yet? }
  UsedPort: Integer;

function DataDir: String;
begin
  Result := ExpandConstant('{commonappdata}\RDU');
end;

function IsFirstInstall: Boolean;
begin
  Result := FreshInstall;
end;

function ReadPort: Integer;
begin
  Result := StrToIntDef(Trim(PortPage.Values[0]), 0);
end;

function SiteUrl(Param: String): String;
begin
  if UsedPort = 80 then Result := 'http://localhost'
  else Result := 'http://localhost:' + IntToStr(UsedPort);
end;

procedure InitializeWizard;
var
  Saved: String;
  Default: Integer;
begin
  Default := 80;
  FreshInstall := not FileExists(DataDir + '\.env');
  { Upgrade: keep the port chosen last time. }
  if LoadStringFromFile(DataDir + '\install.json', Saved) then
  begin
    if Pos('"port":', Saved) > 0 then
    begin
      Delete(Saved, 1, Pos('"port":', Saved) + 6);
      Default := StrToIntDef(Trim(Copy(Saved, 1, Pos(',', Saved) - 1)), 80);
    end;
  end;
  PortPage := CreateInputQueryPage(wpSelectDir, 'Web address', 'Which port should RDU Dashboard use?',
    'Other computers open it as http://<this computer>:<port>. Port 80 means no ":port" is needed. ' +
    'If 80 is taken by another program, the installer switches to 8080 by itself.');
  PortPage.Add('Port:', False);
  PortPage.Values[0] := IntToStr(Default);
end;

function NextButtonClick(CurPageID: Integer): Boolean;
begin
  Result := True;
  if CurPageID = PortPage.ID then
    if (ReadPort < 1) or (ReadPort > 65535) then
    begin
      MsgBox('Enter a port between 1 and 65535 (80 is the usual choice).', mbError, MB_OK);
      Result := False;
    end;
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  ResultCode: Integer;
begin
  { Upgrade: stop the running service so its files can be replaced. Nothing to do on a first install. }
  if FileExists(ExpandConstant('{app}\runtime\pre-uninstall.ps1')) then
    Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'),
      '-NoProfile -ExecutionPolicy Bypass -File "' + ExpandConstant('{app}\runtime\pre-uninstall.ps1') + '" -InstallDir "' + ExpandConstant('{app}') + '"',
      '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  Result := '';
end;

procedure CurStepChanged(CurStep: TSetupStep);
var
  ResultCode: Integer;
  Saved: String;
begin
  if CurStep = ssPostInstall then
  begin
    UsedPort := ReadPort;
    WizardForm.StatusLabel.Caption := 'Setting up the database and the service ...';
    if Exec(ExpandConstant('{sys}\WindowsPowerShell\v1.0\powershell.exe'),
        '-NoProfile -ExecutionPolicy Bypass -File "' + ExpandConstant('{app}\runtime\post-install.ps1') + '"' +
        ' -InstallDir "' + ExpandConstant('{app}') + '" -DataDir "' + DataDir + '" -Port ' + IntToStr(UsedPort),
        '', SW_HIDE, ewWaitUntilTerminated, ResultCode) and (ResultCode = 0) then
    begin
      InstalledOk := True;
      { post-install may have moved from 80 to 8080: read what it settled on }
      if FileExists(DataDir + '\install.json') then
      begin
        if LoadStringFromFile(DataDir + '\install.json', Saved) and (Pos('"port":', Saved) > 0) then
        begin
          Delete(Saved, 1, Pos('"port":', Saved) + 6);
          UsedPort := StrToIntDef(Trim(Copy(Saved, 1, Pos(',', Saved) - 1)), UsedPort);
        end;
      end;
    end
    else
      MsgBox('The files were installed but the service could not be started.' + #13#10 + #13#10 +
        'Details: ' + DataDir + '\logs\install.log' + #13#10 +
        'Fix the cause (for example a port that is in use) and run this installer again; nothing is lost.', mbError, MB_OK);
  end;
end;

procedure CurPageChanged(CurPageID: Integer);
var
  Code: String;
begin
  if (CurPageID = wpFinished) and InstalledOk then
  begin
    if LoadStringFromFile(DataDir + '\storage\app\private\config\setup-code.txt', Code) then
      WizardForm.FinishedLabel.Caption :=
        'RDU Dashboard is running at ' + SiteUrl('') + #13#10 + #13#10 +
        'SETUP CODE (type it on the first page of the setup wizard):' + #13#10 + Trim(Code) + #13#10 + #13#10 +
        'The code is also kept in ' + DataDir + '\storage\app\private\config\setup-code.txt (administrators only). ' +
        'Back up ' + DataDir + '\.env: without its APP_KEY the saved HOSxP password cannot be read.'
    else
      WizardForm.FinishedLabel.Caption :=
        'RDU Dashboard was updated and is running at ' + SiteUrl('') + '. Your data and settings were kept.';
  end;
end;
