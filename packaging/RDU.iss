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
Name: "{autoprograms}\RDU Dashboard (command prompt)"; Filename: "{cmd}"; Parameters: "/k cd /d ""{app}"" && echo Type: rdu list"; WorkingDir: "{app}"

[UninstallRun]
Filename: "{sys}\WindowsPowerShell\v1.0\powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{app}\runtime\pre-uninstall.ps1"" -InstallDir ""{app}"""; Flags: runhidden waituntilterminated; RunOnceId: "RduRemoveService"

[UninstallDelete]
Type: files; Name: "{autoprograms}\RDU Dashboard.url"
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

{ Reads "port": N from install.json (written by post-install.ps1); Fallback if missing or unreadable. }
function SavedPort(Fallback: Integer): Integer;
var
  Json: AnsiString;
  Digits: String;
  I: Integer;
begin
  Result := Fallback;
  if not LoadStringFromFile(DataDir + '\install.json', Json) then Exit;
  I := Pos('"port":', String(Json));
  if I = 0 then Exit;
  Digits := '';
  I := I + 7;
  while (I <= Length(Json)) and ((Json[I] = ' ') or ((Json[I] >= '0') and (Json[I] <= '9'))) do
  begin
    if Json[I] <> ' ' then Digits := Digits + Json[I];
    I := I + 1;
  end;
  Result := StrToIntDef(Digits, Fallback);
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

{ Web servers installed on this PC, running or not. A stopped one does not show as a busy port, but would find 80
  taken the next time it starts. Empty when none. }
procedure AddName(var Found: String; Name: String);
begin
  if Pos(Name, Found) = 0 then
  begin
    if Found <> '' then Found := Found + ', ';
    Found := Found + Name;
  end;
end;

function HasService(Name: String): Boolean;
begin
  Result := RegKeyExists(HKLM, 'SYSTEM\CurrentControlSet\Services\' + Name);
end;

function OtherWebServers: String;
var
  Found: String;
begin
  Found := '';
  if FileExists('C:\xampp\apache\bin\httpd.exe') or FileExists('D:\xampp\apache\bin\httpd.exe') then AddName(Found, 'XAMPP');
  if HasService('W3SVC') then AddName(Found, 'IIS');
  if HasService('Apache2.4') or HasService('Apache2.2') then AddName(Found, 'Apache');
  if HasService('wampapache64') or HasService('wampapache') then AddName(Found, 'WampServer');
  if HasService('nginx') or FileExists('C:\nginx\nginx.exe') then AddName(Found, 'nginx');
  if FileExists('C:\laragon\laragon.exe') then AddName(Found, 'Laragon');
  Result := Found;
end;

function PortWarningText(Found: String): String;
begin
  Result := 'เครื่องนี้มีโปรแกรมเว็บอื่นติดตั้งอยู่: ' + Found + #13#10 + #13#10 +
    'ถ้า RDU Dashboard ใช้พอร์ต 80 ระบบเดิมอาจเปิดไม่ขึ้น (แม้ตอนนี้จะปิดอยู่)' + #13#10 +
    'แนะนำให้ใช้พอร์ต 8080 แล้วเข้าใช้งานด้วย http://ชื่อเครื่อง:8080' + #13#10 + #13#10 +
    'ยืนยันใช้พอร์ต 80 หรือไม่' + #13#10 + '(เลือก No เพื่อกลับไปใช้ 8080)';
end;

procedure InitializeWizard;
var
  Default: Integer;
begin
  FreshInstall := not FileExists(DataDir + '\.env');
  { Upgrade: keep the port chosen last time. }
  Default := SavedPort(80);
  if FreshInstall and (OtherWebServers <> '') then Default := 8080;
  PortPage := CreateInputQueryPage(wpSelectDir, 'Web address', 'Which port should RDU Dashboard use?',
    'Other computers open it as http://<this computer>:<port>. Port 80 means no ":port" is needed. ' +
    'If 80 is taken by another program, the installer switches to 8080 by itself.');
  if OtherWebServers <> '' then
    PortPage.SubCaptionLabel.Caption := 'เครื่องนี้มีเว็บอื่น (' + OtherWebServers + ') ควรใช้ 8080 หรือเลขอื่นที่ว่าง กันพอร์ตชน' + #13#10 +
      'ผู้ใช้จะเข้าด้วย http://ชื่อเครื่อง:พอร์ต';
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
    end
    else if (ReadPort = 80) and (OtherWebServers <> '') and (FreshInstall or (SavedPort(0) <> 80)) then
      if SuppressibleMsgBox(PortWarningText(OtherWebServers), mbConfirmation, MB_YESNO or MB_DEFBUTTON2, IDYES) <> IDYES then
      begin
        PortPage.Values[0] := '8080';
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
  Reason: AnsiString;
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
      UsedPort := SavedPort(UsedPort);
      { The shortcut is written here, not in [Icons], because the final port is only known now. }
      SaveStringToFile(ExpandConstant('{autoprograms}\RDU Dashboard.url'), '[InternetShortcut]' + #13#10 + 'URL=' + SiteUrl('') + #13#10, False);
    end
    else
    begin
      Reason := 'unknown (see the log)';
      if LoadStringFromFile(DataDir + '\logs\last-error.txt', Reason) then Reason := Trim(String(Reason));
      MsgBox('The files were installed but RDU Dashboard could not be started.' + #13#10 + #13#10 +
        'Reason: ' + String(Reason) + #13#10 + #13#10 +
        'Log: ' + DataDir + '\logs\install.log' + #13#10 +
        'Fix the cause (for example a port that is in use) and run this installer again; nothing is lost.', mbError, MB_OK);
    end;
  end;
end;

{ The popup shown once the install has succeeded: where to open the system, and what to do there, in order. }
function NextStepsText(LocalUrl, OtherPcUrl: String; FirstInstall: Boolean): String;
begin
  if not FirstInstall then
  begin
    Result := 'อัปเดต RDU Dashboard เรียบร้อย ข้อมูลและการตั้งค่าเดิมยังอยู่ครบ' + #13#10 + #13#10 +
      'เปิดใช้งานที่: ' + LocalUrl + #13#10 + 'จากเครื่องอื่นในโรงพยาบาล: ' + OtherPcUrl + #13#10 + #13#10 +
      'กด OK เพื่อเปิดในเบราว์เซอร์';
    Exit;
  end;
  Result := 'ติดตั้ง RDU Dashboard สำเร็จ' + #13#10 + #13#10 +
    'ตั้งค่าครั้งแรกที่: ' + LocalUrl + '/setup' + #13#10 +
    'จากเครื่องอื่นในโรงพยาบาล: ' + OtherPcUrl + '/setup' + #13#10 + #13#10 +
    'ขั้นตอนต่อไป' + #13#10 +
    '  1. กรอกรหัสสถานบริการ 5 หลัก แล้วยืนยันชื่อ' + #13#10 +
    '  2. เชื่อมฐานข้อมูล HOSxP (ผู้ใช้ที่อ่านได้อย่างเดียว)' + #13#10 +
    '  3. ตรวจสิทธิ์ตาราง' + #13#10 +
    '  4. เลือกผู้ดูแลระบบ' + #13#10 +
    '  5. กรอกข้อมูลสถานบริการ' + #13#10 +
    '  6. ตั้งชุดรหัสยา แล้วกดเสร็จสิ้น' + #13#10 + #13#10 +
    'กด OK เพื่อเปิดหน้าตั้งค่าในเบราว์เซอร์';
end;

{ The same address as SiteUrl, by computer name, for the other PCs on the hospital network. }
function OtherPcUrl: String;
begin
  Result := SiteUrl('');
  StringChangeEx(Result, 'localhost', Lowercase(GetComputerNameString), True);
end;

procedure CurPageChanged(CurPageID: Integer);
var
  ErrorCode: Integer;
  Note: String;
begin
  if (CurPageID = wpFinished) and InstalledOk then
  begin
    if IsFirstInstall then
      WizardForm.FinishedLabel.Caption :=
        'RDU Dashboard is running at ' + SiteUrl('') + #13#10 + #13#10 +
        'On the first page of the setup wizard, type your hospital''s 5-digit facility code.' + #13#10 + #13#10 +
        'Back up ' + DataDir + '\.env: without its APP_KEY the saved HOSxP password cannot be read.'
    else
      WizardForm.FinishedLabel.Caption :=
        'RDU Dashboard was updated and is running at ' + SiteUrl('') + '. Your data and settings were kept.' + #13#10 + #13#10 +
        'If the setup was never finished, open ' + SiteUrl('') + '/setup and type your hospital''s 5-digit facility code.';
    if not WizardSilent then
    begin
      Note := '';
      if UsedPort <> 80 then
        Note := #13#10 + #13#10 + 'ใช้พอร์ต ' + IntToStr(UsedPort) + ' — ต้องพิมพ์ :' + IntToStr(UsedPort) + ' ต่อท้ายชื่อเครื่องทุกครั้ง ควรบุ๊กมาร์กไว้';
      MsgBox(NextStepsText(SiteUrl(''), OtherPcUrl, IsFirstInstall) + Note, mbInformation, MB_OK);
      { Straight on to the wizard (a finished one sends the browser to sign-in). As the signed-in user, not the
        installer's administrator. }
      ShellExecAsOriginalUser('open', SiteUrl('') + '/setup', '', '', SW_SHOWNORMAL, ewNoWait, ErrorCode);
    end;
  end;
end;
