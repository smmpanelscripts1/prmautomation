# PRM Automation

Drag-and-drop script builder for admin automations (SSH, FTP, DB, CLI, file transfer). Scripts are stored as JSON under the extension data directory.

Blocks: connection (SSH/FTP/DB/SSL), commands (CLI/script/SQL), files (upload/download). Runtime fills env placeholders such as `$domainName`, `$ftpUser`, `$sshHost`, `$dbName`.

## Install

```bash
blueprint -install prmautomation
```
