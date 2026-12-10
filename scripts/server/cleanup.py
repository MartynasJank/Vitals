#!/usr/bin/env python3
"""Remove expired Laravel file-cache entries and aged disposable telemetry."""
import argparse
import datetime
import fcntl
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import time

PROJECTS = ('moviepicker', 'vitals', 'budget')


def prune_cache(root, now, apply=False):
    result = {'expired_files': 0, 'expired_bytes': 0, 'examined': 0}
    for folder, dirs, names in os.walk(root, followlinks=False):
        dirs[:] = [name for name in dirs if not Path(folder, name).is_symlink()]
        for name in names:
            if not re.fullmatch(r'[a-f0-9]{40}', name):
                continue
            path = Path(folder, name)
            fd = None
            try:
                fd = os.open(path, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK)
                original = os.fstat(fd)
                if not stat.S_ISREG(original.st_mode):
                    continue
                fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
                header = os.read(fd, 10)
                result['examined'] += 1
                if len(header) != 10 or not header.isdigit() or int(header) > now:
                    continue
                current = os.stat(path, follow_symlinks=False)
                if (current.st_dev, current.st_ino, current.st_mtime_ns, current.st_size) != (original.st_dev, original.st_ino, original.st_mtime_ns, original.st_size):
                    continue
                if apply:
                    path.unlink()
                result['expired_files'] += 1
                result['expired_bytes'] += original.st_blocks * 512
            except (FileNotFoundError, BlockingIOError, PermissionError, OSError):
                continue
            finally:
                if fd is not None:
                    os.close(fd)
    return result


def prune_logs(root, cutoff, apply=False):
    removed = 0
    for path in root.glob('*'):
        if path.is_symlink() or not path.is_file():
            continue
        match = re.fullmatch(r'laravel-(\d{4}-\d{2}-\d{2})\.log(?:\.gz)?', path.name)
        if match and datetime.date.fromisoformat(match[1]) < cutoff:
            if apply:
                path.unlink()
            removed += 1
    return removed


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--cache-only', action='store_true')
    args = parser.parse_args()
    lock = open('/run/lock/project-storage-cleanup.lock', 'w')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        print('Cleanup already running', flush=True)
        return
    now = int(time.time())
    for name in PROJECTS:
        root = Path('/var/www') / name / 'storage'
        result = prune_cache(root / 'framework/cache/data', now, args.apply)
        if not args.cache_only:
            result['old_log_files'] = prune_logs(root / 'logs', datetime.datetime.now(datetime.timezone.utc).date() - datetime.timedelta(days=30), args.apply)
        print(json.dumps({'project': name, 'apply': args.apply, **result}), flush=True)


if __name__ == '__main__':
    main()
