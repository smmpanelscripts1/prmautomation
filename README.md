# PRM Automation

Blueprint eklentisi: sürükle-bırak ile otomasyon scriptleri oluşturur.

## Ne işe yarar?

Admin panelinde blokları sürükleyerek akış yazarsın (SSH, FTP, DB, CLI, dosya).
Örnek: otomatik WordPress veya Flarum kurulumu.

Scriptler JSON olarak saklanır. Dış tetikleme (sipariş, webhook, hosting event) sonraki adımda bağlanacak.

## Bloklar

- **Bağlantı:** SSH, FTP, Database, SSL (Cloudflare)
- **Komutlar:** CLI, Script çalıştır, SQL query
- **Dosya:** Upload, Download

## Ortam değişkenleri

Backend tetiklediğinde doldurulur: `$domainName`, `$ftpUser`, `$sshHost`, `$dbName`, …

## Install

Blueprint ile `prmautomation` klasörünü yükle / sync et. Admin → Extensions → PRM Automation.
