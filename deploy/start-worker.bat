@echo off
chcp 65001 >nul
title JTS Build Worker
echo ============================================
echo   JTS Build Worker 启动器
echo   需要 jtsworker.exe 与 jtsbuild.exe 放在同一目录
echo ============================================
echo.
set /p API=请输入平台地址（例如 http://example.com/jts 或 http://127.0.0.1:8080）:
set /p KEY=请输入管理后台「系统设置」里的 Worker Key:
if "%API%"=="" goto :end
if "%KEY%"=="" goto :end
echo.
jtsworker.exe -api "%API%" -key "%KEY%"
echo.
echo Worker 已退出。
:end
pause
