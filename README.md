# PRM Automation

Drag-and-drop script builder for admin automations (SSH, FTP, DB, CLI, file transfer). Scripts are stored as JSON under the extension data directory.

Blocks: connection (SSH/FTP/DB/SSL), commands (CLI/script/SQL), files (upload/download). Runtime fills env placeholders such as `$domainName`, `$ftpUser`, `$sshHost`, `$dbName`.

## Export / Import

**Export** downloads a `*.prm.zip`: `script.json` + `examples/` (real helper `.php` / `.sh` files).

**Import** accepts `.prm.zip` or `.prm.json` / bare JSON — restores the script and writes helpers into `examples/`, rewriting paths to this panel’s `/blueprint_extensions/prmautomation/examples/…`.

After a fresh OS/Ptero install, also run once as root:

```bash
bash /blueprint_extensions/prmautomation/examples/install-host-privs.sh
```

## Install

```bash
blueprint -install prmautomation
```

