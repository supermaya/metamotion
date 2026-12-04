@echo off
setlocal EnableExtensions DisableDelayedExpansion
chcp 65001 >nul

set "SOURCE=%~dp0."
set "DEST=C:\xampp\htdocs\metamotion"
set "APP_FILES=index.html index_en.html index_cn.html info01_kr.html info01_en.html info01_cn.html info02_kr.html info02_en.html info02_cn.html admin.html api.php auth.php upload.php config.php"
set "ASSET_DIRS=assets info01_en_files info02_en_files"

if not exist "C:\xampp\htdocs\" (
    echo [오류] C:\xampp\htdocs 폴더를 찾을 수 없습니다.
    goto :failed
)

for %%F in (%APP_FILES% .htaccess) do (
    if not exist "%SOURCE%\%%F" (
        echo [오류] 프로젝트 파일을 찾을 수 없습니다: %%F
        goto :failed
    )
)
for %%D in (%ASSET_DIRS%) do (
    if not exist "%SOURCE%\%%D\" (
        echo [오류] 프로젝트 폴더를 찾을 수 없습니다: %%D
        goto :failed
    )
)

REM Stop before any copy when an existing local config differs.
if exist "%DEST%\config.php" (
    fc /b "%DEST%\config.php" "%SOURCE%\config.php" >nul 2>&1
    if errorlevel 1 (
        echo [오류] 설치 폴더의 config.php가 프로젝트와 다릅니다.
        echo SETUP_GUIDE.md에 따라 DB 설정을 환경 변수로 옮기고,
        echo 기존 config.php를 htdocs 바깥에 보관한 후 다시 실행하세요.
        goto :failed
    )
)

if not exist "%DEST%\" (
    mkdir "%DEST%"
    if errorlevel 1 goto :failed
)

for %%F in (%APP_FILES%) do (
    copy /b /y "%SOURCE%\%%F" "%DEST%\%%F" >nul
    if errorlevel 1 (
        echo [오류] 복사에 실패했습니다: %%F
        goto :failed
    )
)

for %%D in (%ASSET_DIRS%) do (
    robocopy "%SOURCE%\%%D" "%DEST%\%%D" /E /R:1 /W:1 /NP
    if errorlevel 8 (
        echo [오류] 복사에 실패했습니다: %%D
        goto :failed
    )
)

if exist "%DEST%\.htaccess" (
    fc /b "%DEST%\.htaccess" "%SOURCE%\.htaccess" >nul 2>&1
    if errorlevel 1 (
        echo [안내] 기존 .htaccess를 보존했습니다. 저장소의 새 규칙과 비교해 반영하세요.
    )
) else (
    copy /b /y "%SOURCE%\.htaccess" "%DEST%\.htaccess" >nul
    if errorlevel 1 goto :failed
)

echo.
echo [완료] 프로젝트 파일을 복사했습니다: %DEST%
echo SETUP_GUIDE.md에 따라 DB를 준비하고 Apache와 MySQL을 시작하세요.
echo http://localhost/metamotion/index.html
pause
exit /b 0

:failed
echo 배포를 완료하지 못했습니다.
pause
exit /b 1
