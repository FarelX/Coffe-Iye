@echo off
title KOPI IYE - Cloudflare Tunnel (QR Scan dari HP)
echo ============================================================
echo   KOPI IYE - Cloudflare Quick Tunnel
echo ============================================================
echo.
echo Pastikan Laragon (Apache + MySQL) sudah START!
echo Setelah muncul link https://xxxxx.trycloudflare.com :
echo   1. Buka: https://xxxxx.trycloudflare.com/coffe_iye/meja_qr.php
echo      (atau copy link https://xxxxx.trycloudflare.com/coffe_iye
echo       ke kolom "Alamat URL Tujuan QR Code" lalu klik Update QR)
echo   2. Scan QR Code langsung dari kamera HP!
echo.
echo Jangan tutup jendela ini selama presentasi berlangsung.
echo ============================================================
echo.
"D:\laragon\usr\bin\cloudflared.exe" tunnel --url http://localhost:80
pause
