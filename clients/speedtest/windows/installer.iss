; 星屿测速 Windows 安装包（Inno Setup 6）。CI 传入 AppVersion / SourceDir / OutDir。
#ifndef AppVersion
  #define AppVersion "1.0.0"
#endif

[Setup]
AppId={{6C1E2A57-3F4B-4D8E-9A61-5B7C0E9D2F31}
AppName=星屿测速
AppVersion={#AppVersion}
AppPublisher=星屿 StarLink
DefaultDirName={autopf}\StarLinkSpeedTest
DefaultGroupName=星屿测速
DisableProgramGroupPage=yes
OutputDir={#OutDir}
OutputBaseFilename=StarLinkSpeedTest-{#AppVersion}-windows-x64-setup
SetupIconFile=runner\resources\app_icon.ico
UninstallDisplayIcon={app}\starlink_speedtest.exe
Compression=lzma2/max
SolidCompression=yes
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
PrivilegesRequired=lowest
PrivilegesRequiredOverridesAllowed=dialog
WizardStyle=modern
CloseApplications=yes

[Languages]
Name: "chs"; MessagesFile: "ChineseSimplified.isl"

[Tasks]
Name: "desktopicon"; Description: "创建桌面快捷方式"; GroupDescription: "附加图标:"

[Files]
Source: "{#SourceDir}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\星屿测速"; Filename: "{app}\starlink_speedtest.exe"
Name: "{autodesktop}\星屿测速"; Filename: "{app}\starlink_speedtest.exe"; Tasks: desktopicon

[Run]
Filename: "{app}\starlink_speedtest.exe"; Description: "立即打开星屿测速"; Flags: nowait postinstall skipifsilent

[UninstallRun]
Filename: "{cmd}"; Parameters: "/C taskkill /IM mihomo.exe /F"; Flags: runhidden; RunOnceId: "KillCore"
