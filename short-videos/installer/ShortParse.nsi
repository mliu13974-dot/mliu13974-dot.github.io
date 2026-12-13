; ShortParse 安装包脚本（NSIS 3）
; 编译：makensis /DSOURCE_DIR=... installer\ShortParse.nsi

Unicode true
!include "MUI2.nsh"
!include "FileFunc.nsh"

!ifndef ROOT
  !define ROOT "${__FILEDIR__}.."
!endif
!define ICON_FILE "${ROOT}\build\icon.ico"
!ifndef SOURCE_DIR
  !define SOURCE_DIR "${ROOT}\dist\ShortParse-win32-x64"
!endif

!define APP_NAME "ShortParse"
!define APP_VERSION "1.0.0"
!define APP_EXE "ShortParse.exe"
!define APP_PUBLISHER "ShortParse"
!define UNINST_KEY "Software\Microsoft\Windows\CurrentVersion\Uninstall\ShortParse"

Name "${APP_NAME} 短视频解析"
OutFile "${ROOT}\dist\ShortParse-Setup-${APP_VERSION}.exe"
InstallDir "$LOCALAPPDATA\Programs\ShortParse"
InstallDirRegKey HKCU "Software\ShortParse" "InstallDir"
RequestExecutionLevel user
SetCompressor /SOLID lzma
SetCompressorDictSize 64
BrandingText "${APP_NAME} ${APP_VERSION}"
ShowInstDetails hide
ShowUninstDetails hide

VIProductVersion "1.0.0.0"
VIAddVersionKey "ProductName" "${APP_NAME}"
VIAddVersionKey "FileDescription" "${APP_NAME} 安装程序"
VIAddVersionKey "FileVersion" "1.0.0.0"
VIAddVersionKey "ProductVersion" "${APP_VERSION}"
VIAddVersionKey "CompanyName" "${APP_PUBLISHER}"
VIAddVersionKey "LegalCopyright" "${APP_PUBLISHER}"

!define MUI_ICON "${ICON_FILE}"
!define MUI_UNICON "${ICON_FILE}"
!define MUI_ABORTWARNING
!define MUI_WELCOMEPAGE_TITLE "安装 ${APP_NAME}"
!define MUI_WELCOMEPAGE_TEXT "将在这台电脑上安装 ${APP_NAME} 短视频解析。$\r$\n$\r$\n安装后桌面会出现 ShortParse 图标，双击即可使用，无需另外安装浏览器或运行环境。$\r$\n$\r$\n点击「下一步」继续。"
!define MUI_FINISHPAGE_RUN "$INSTDIR\${APP_EXE}"
!define MUI_FINISHPAGE_RUN_TEXT "立即运行 ${APP_NAME}"
!define MUI_FINISHPAGE_LINK "打开程序所在文件夹"
!define MUI_FINISHPAGE_LINK_LOCATION "$INSTDIR"

!insertmacro MUI_PAGE_WELCOME
!insertmacro MUI_PAGE_DIRECTORY
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH

!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES

!insertmacro MUI_LANGUAGE "SimpChinese"
!insertmacro MUI_LANGUAGE "English"

Function .onInit
  ; 已安装则沿用上次目录
  ReadRegStr $0 HKCU "Software\ShortParse" "InstallDir"
  StrCmp $0 "" done
  StrCpy $INSTDIR $0
done:
FunctionEnd

Section "ShortParse" SecMain
  SectionIn RO

  ; 关闭正在运行的旧版本
  nsExec::Exec 'taskkill /IM ${APP_EXE} /F'
  Pop $0
  Sleep 800

  SetOutPath "$INSTDIR"
  File /r "${SOURCE_DIR}\*.*"

  CreateShortcut "$DESKTOP\ShortParse.lnk" "$INSTDIR\${APP_EXE}" "" "$INSTDIR\${APP_EXE}" 0
  CreateDirectory "$SMPROGRAMS\ShortParse"
  CreateShortcut "$SMPROGRAMS\ShortParse\ShortParse.lnk" "$INSTDIR\${APP_EXE}" "" "$INSTDIR\${APP_EXE}" 0
  CreateShortcut "$SMPROGRAMS\ShortParse\卸载 ShortParse.lnk" "$INSTDIR\Uninstall.exe"

  WriteUninstaller "$INSTDIR\Uninstall.exe"

  WriteRegStr HKCU "Software\ShortParse" "InstallDir" "$INSTDIR"
  WriteRegStr HKCU "${UNINST_KEY}" "DisplayName" "ShortParse 短视频解析"
  WriteRegStr HKCU "${UNINST_KEY}" "DisplayIcon" "$INSTDIR\${APP_EXE}"
  WriteRegStr HKCU "${UNINST_KEY}" "DisplayVersion" "${APP_VERSION}"
  WriteRegStr HKCU "${UNINST_KEY}" "Publisher" "${APP_PUBLISHER}"
  WriteRegStr HKCU "${UNINST_KEY}" "InstallLocation" "$INSTDIR"
  WriteRegStr HKCU "${UNINST_KEY}" "UninstallString" '"$INSTDIR\Uninstall.exe"'
  WriteRegDWORD HKCU "${UNINST_KEY}" "NoModify" 1
  WriteRegDWORD HKCU "${UNINST_KEY}" "NoRepair" 1

  ${GetSize} "$INSTDIR" "/S=0K" $0 $1 $2
  IntFmt $0 "0x%08X" $0
  WriteRegDWORD HKCU "${UNINST_KEY}" "EstimatedSize" "$0"
SectionEnd

Section "Uninstall"
  nsExec::Exec 'taskkill /IM ${APP_EXE} /F'
  Pop $0
  Sleep 800

  Delete "$DESKTOP\ShortParse.lnk"
  Delete "$SMPROGRAMS\ShortParse\ShortParse.lnk"
  Delete "$SMPROGRAMS\ShortParse\卸载 ShortParse.lnk"
  RMDir "$SMPROGRAMS\ShortParse"

  ; 安全保护：只删除像安装目录的路径
  StrLen $1 "$INSTDIR"
  IntCmp $1 12 uninst_ok uninst_abort uninst_ok
uninst_ok:
  RMDir /r "$INSTDIR"
  Goto uninst_reg
uninst_abort:
  MessageBox MB_ICONEXCLAMATION "安装目录看起来异常（$INSTDIR），已跳过删除文件。请手动清理。" /SD IDOK
uninst_reg:
  DeleteRegKey HKCU "${UNINST_KEY}"
  DeleteRegKey HKCU "Software\ShortParse"
SectionEnd
