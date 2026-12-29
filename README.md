# akkoma2gotosocial

A one-shot PHP CLI converter that imports an Akkoma (Pleroma-compatible) PostgreSQL database into a GoToSocial PostgreSQL database. It converts the database rows directly; it does not run the two applications or call their import APIs.

**Note** : this code is entirely written by AI and tested only on Akkoma 3.10.

## Requirements

- PHP CLI 8.1 or newer, with `pdo_pgsql`, `mbstring`, `bcmath`, and `openssl` enabled.
- PostgreSQL access to both the Akkoma source DB and GoToSocial target DB.
- A GoToSocial instance initialized for the **same domain** as Akkoma. The target server must be stopped while the import runs.
- Optional for local media copying: Akkoma's upload/static directories and GoToSocial's `storage-local-base-path`. `ffmpeg` is optional and is used for probing some audio/video files.

The bundled `gtsschema.sql` is a schema dump from GoToSocial v0.22.3. Prefer creating the target schema with the GoToSocial version you plan to run: start GoToSocial once, then stop it before importing. If the target DB has no GoToSocial schema, the converter can create one from the bundled dump; that fallback is version-specific.

## Before you import

1. Make verified backups of **both databases** and the GoToSocial storage directory.
2. Keep the old Akkoma instance available until remote servers have re-fetched local profiles. Local signing keys are preserved, but the conversion rewrites local actor URLs to GoToSocial's canonical paths on the same domain.
3. Run a dry-run first. It builds a projected report in a transaction and rolls the DB changes back; it does not copy media or emit usable reset tokens.
4. By default, the converter refuses to import into a populated GoToSocial database. `--allow-wipe=1` is destructive: it deletes GoToSocial user data and application rows before importing. Each run creates new GoToSocial ULIDs, so a wipe-and-rerun changes imported IDs and invalidates previously issued OAuth tokens/references; re-create any client applications you need. Only use it after checking your backups and target DB.

A dry-run can inspect a populated target without `--allow-wipe=1`; the temporary wipe/import is rolled back. The only files it writes are the report and a password-token file containing a dry-run warning.

## Configuration and quick start

For production, put credentials in a protected config file instead of command-line arguments. The config format is simple `KEY=VALUE` (one setting per line; `#` starts a comment). Restrict access because it contains database credentials:

```sh
umask 077
cat > migration.conf <<'EOF'
akkoma-dsn=postgres://akkoma:CHANGE_ME@127.0.0.1:5432/akkoma
gts-dsn=postgres://gotosocial:CHANGE_ME@127.0.0.1:5432/gotosocial
domain=example.org
scheme=https
emoji-dir=/var/lib/akkoma/static/emoji
uploads-dir=/var/lib/akkoma/static/media
storage-dir=/var/lib/gotosocial/storage
output-dir=/var/lib/akkoma2gotosocial/output
EOF
chmod 600 migration.conf
```

Run a dry-run and inspect `report.txt`:

```sh
php convert.php --config=migration.conf --dry-run=1
```

Then, with GoToSocial still stopped, perform the actual import:

```sh
php convert.php --config=migration.conf
```

If the target contains user data, the command stops with a safety error. After confirming that replacing that data is intended and backed up, rerun with:

```sh
php convert.php --config=migration.conf --allow-wipe=1
```

Options supplied on the command line override values in the config file. See `php convert.php --help` for all options. The converter does not echo DSNs to its log, but still protect config files and output files.

### Media directories

- `--emoji-dir`: Akkoma `STATIC-DIR/emoji` (custom emoji packs).
- `--uploads-dir`: Akkoma `STATIC-DIR/media` (lets the importer find local upload files without downloading them).
- `--storage-dir`: GoToSocial's configured `storage-local-base-path`.

If `--storage-dir` is omitted, media rows can still point back to their source URLs, but the files are not copied into GoToSocial storage. A dry-run never creates or changes files in the storage directory.

## What is converted

- Local accounts and local-user credentials; optionally referenced remote accounts.
- Posts, replies, visibility, content warnings, attachments, hashtags, mentions, custom emoji, polls and boosts.
- Follows, follow requests, blocks, likes, bookmarks, pinned posts and notification markers.
- Local account RSA signing keys, converted to GoToSocial's key representation.

Remote statuses are not imported by default; enable them with `--import-remote-statuses=1`. Emoji import defaults to enabled but requires `--emoji-dir`. Media files are copied only when `--storage-dir` is supplied.

Some source data cannot be migrated exactly. Akkoma password hashes are not reusable, so local users receive a random password. The converter can persist and export reset tokens to `password-reset-tokens.tsv` (file mode 0600), but a reset token is not itself a reset URL and reset-flow support depends on the GoToSocial version. In the tested v0.22.3 build, no browser password-reset route was available; arrange password provisioning with an admin-supported method for the GoToSocial version you deploy. Akkoma 2FA secrets are not carried over. If a referenced remote account has no public key in Akkoma's DB, the converter uses a placeholder and reports that signature validation will need a refresh.

GoToSocial v0.22.3 does not implement public HTML views of tag timelines. An imported hashtag can therefore open a tag page that says “There's nothing here” even though the tag is present on the status and the authenticated API tag timeline returns it. This is a GoToSocial web-view limitation, not a failed tag import.

## Output files

The output directory contains:

- `report.txt`: source/target counts, converted/skipped counts, and warnings.
- `password-reset-tokens.tsv`: account, email, and reset token (when enabled). Treat this as a secret; it is created with mode 0600. On a dry-run it contains only a warning because all generated DB tokens were rolled back.

The target DB transaction is committed before media files are copied. Back up both the database and the storage directory; filesystem copies are not part of the SQL transaction.

## Development checks

Syntax-check the PHP files and run the standalone RSA serialization check:

```sh
for f in convert.php src/*.php tests/*.php; do php -l "$f"; done
php tests/test-rsa-key.php
```

`tests/build-akkoma-fixture.php` creates a small Akkoma-like source database for manual testing. **It drops and recreates tables in the database passed to it**, so only use it with a disposable test DB:

```sh
php tests/build-akkoma-fixture.php \
  'pgsql:host=127.0.0.1;dbname=akkoma_fixture' \
  fixture_user fixture_password /tmp/akkoma-fixture/emoji
```

Then point a dry-run or test import at that fixture and a separate disposable GoToSocial DB. The fixture builder is not a production backup/restore tool.
