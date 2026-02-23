@echo off
TITLE ASRIEL AML SUITE - SERVIDOR PORTATIL
COLOR 0A
MODE con:cols=90 lines=30

:CHECK_PHP
cls
echo ====================================================
echo      INICIANDO SISTEMA DE GESTION DE RIESGO AML
echo                  ASRIEL S.A.
echo ====================================================
echo.
echo [DIAGNOSTICO]
echo Directorio actual: %~dp0
echo.

:: 1. Buscar PHP en el PATH del sistema
echo [1/3] Buscando 'php' en variables de entorno...
where php >nul 2>nul
IF %ERRORLEVEL% EQU 0 (
    echo    - PHP encontrado en el sistema.
    set PHP_CMD=php
    GOTO START_SERVER
) ELSE (
    echo    - No se encontro 'php' globalmente.
)

:: 2. Buscar PHP en rutas comunes de XAMPP (C:, D:, E:, F:)
echo [2/3] Buscando PHP en carpetas de XAMPP...

FOR %%D IN (C D E F) DO (
    IF EXIST "%%D:\xampp\php\php.exe" (
        set PHP_CMD="%%D:\xampp\php\php.exe"
        echo    - PHP encontrado en %%D:\xampp\php\php.exe
        GOTO START_SERVER
    )
)

:: 3. Si falla todo, preguntar al usuario
COLOR 4F
echo.
echo [ADVERTENCIA] No se encontro PHP automaticamente.
echo.
echo El sistema necesita saber donde esta instalado "php.exe".
echo Tip: Generalmente esta en C:\xampp\php o C:\Program Files\PHP
echo.
echo Por favor, ingresa la ruta de la carpeta XAMPP o PHP.
echo (Ejemplo: si escribes "C:\xampp", buscaremos alli).
echo.
set /p MANUAL_PATH="Ruta (o presiona ENTER para cancelar): "

IF "%MANUAL_PATH%"=="" (
    goto ERROR_CRITICO
)

:: Limpiar comillas
set MANUAL_PATH=%MANUAL_PATH:"=%

:: BUSQUEDA INTELIGENTE
echo Buscando php.exe en "%MANUAL_PATH%"...

:: Caso 1: Ruta directa
IF EXIST "%MANUAL_PATH%\php.exe" (
    set PHP_CMD="%MANUAL_PATH%\php.exe"
    goto FOUND_MANUAL
)

:: Caso 2: Subcarpeta php
IF EXIST "%MANUAL_PATH%\php\php.exe" (
    set PHP_CMD="%MANUAL_PATH%\php\php.exe"
    goto FOUND_MANUAL
)

:: Caso 3: Subcarpeta xampp\php (por si pone solo C:)
IF EXIST "%MANUAL_PATH%\xampp\php\php.exe" (
    set PHP_CMD="%MANUAL_PATH%\xampp\php\php.exe"
    goto FOUND_MANUAL
)

echo.
echo [ERROR] No encontramos 'php.exe' en esa carpeta ni en sus subcarpetas comunes.
echo Intenta buscar "php.exe" en tu explorador de archivos para ver donde esta.
pause
goto CHECK_PHP

:FOUND_MANUAL
echo OK! Encontrado en %PHP_CMD%
goto START_SERVER

:ERROR_CRITICO
echo.
echo No se puede iniciar sin PHP.
pause
exit

:START_SERVER
COLOR 0A
echo.
echo [EXITO] Servidor PHP detectado.
echo.
echo Iniciando servidor web local puerto 8000...
echo Accede a: http://localhost:8000
echo.
echo ----------------------------------------------------
echo  NO CIERRES ESTA VENTANA NEGRA MIENTRAS USAS LA WEB
echo ----------------------------------------------------
echo.

:: Lanzar navegador
timeout /t 2 >nul
start http://localhost:8000/index.php

:: Iniciar servidor (bloqueante)
%PHP_CMD% -S localhost:8000
pause
