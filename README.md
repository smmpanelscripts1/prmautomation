# PRM Automation

Drag-and-drop script builder for admin automations (SSH, FTP, DB, CLI, file transfer). Scripts are stored as JSON under the extension data directory.

Blocks: connection (SSH/FTP/DB/SSL), commands (CLI/script/SQL), files (upload/download). Runtime fills env placeholders such as `$domainName`, `$ftpUser`, `$sshHost`, `$dbName`.

## Install

```bash
blueprint -install prmautomation
```

Blueprint does **not** ship the custom `examples/` folder by itself (only known dirs like `lib` / `components` / `data`). After `-install`, copy helpers from the package/repo into:

`.blueprint/extensions/prmautomation/examples/`

(Peto’s install scripts do this automatically.)

`install-host-privs.sh` and the WP/Flarum helpers live in git under `examples/`. Only `examples/smm-*` packs are gitignored (private).

## Local mode (same-machine installs) — required once

When the run form uses **local** mode (`sshHost=local`), the panel user (`www-data`) must escalate the install helpers via passwordless sudo.

**Run once as root** on each panel host (fresh OS / reimage / new machine):

```bash
bash /blueprint_extensions/prmautomation/examples/install-host-privs.sh
```

This writes `/etc/sudoers.d/prmautomation` (NOPASSWD only for the known helper scripts) and creates the working dirs. You do **not** need to re-run it on every script import — only when the host is new or that sudoers file is missing.

If Local mode shows a privilege hint in the UI, this script has not been applied yet.

## Export / Import

**Export** downloads a `*.prm.zip`: `script.json` + `examples/` (real helper `.php` / `.sh` files).

**Import** accepts `.prm.zip` or `.prm.json` / bare JSON — restores the script and writes helpers into `examples/`, rewriting paths to this panel’s `/blueprint_extensions/prmautomation/examples/…`.
