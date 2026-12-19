"""Load the owner-provided WordPress SQL gzip into an isolated local database.

The source archive is streamed directly to MySQL. Never point this at a live host.
"""
import gzip
import subprocess
import sys

if len(sys.argv) != 2:
    raise SystemExit('Usage: python scripts/load-legacy-db.py <source.sql.gz>')

database = 'edaps_legacy_source'
mysql = r'C:\xampp\mysql\bin\mysql.exe'
check = subprocess.run([mysql, '-u', 'root', '-N', '-e', f"SHOW DATABASES LIKE '{database}'"], capture_output=True, text=True, check=True)
if check.stdout.strip():
    raise SystemExit(f'{database} already exists; refusing to overwrite it')
subprocess.run([mysql, '-u', 'root', '-e', f'CREATE DATABASE `{database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'], check=True)
try:
    with gzip.open(sys.argv[1], 'rb') as backup:
        process = subprocess.Popen([mysql, '-u', 'root', '--default-character-set=utf8mb4', database], stdin=subprocess.PIPE, stderr=subprocess.PIPE)
        try:
            first = backup.readline()
            if not first.startswith(b'/*M!999999'):
                process.stdin.write(first)
            try:
                while chunk := backup.read(1024 * 1024):
                    process.stdin.write(chunk)
            except BrokenPipeError:
                pass
            try:
                process.stdin.close()
            except BrokenPipeError:
                pass
            errors = process.stderr.read().decode('utf-8', 'replace')
            if process.wait() != 0:
                raise RuntimeError(errors)
        finally:
            if process.poll() is None:
                process.kill()
                process.wait()
    print(f'Loaded SQL backup into isolated local database {database}')
except Exception:
    subprocess.run([mysql, '-u', 'root', '-e', f'DROP DATABASE `{database}`'], check=False)
    raise
