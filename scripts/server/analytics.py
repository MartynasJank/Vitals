#!/usr/bin/env python3
"""Bounded, indexed retention of request analytics only."""
import argparse
import datetime
import fcntl
import json
import subprocess
import time

TABLES = (
    ('moviepicker', 'page_views', 'created_at'),
    ('moviepicker', 'tmdb_request_logs', 'created_at'),
    ('vitals', 'nginx_hits', 'timestamp'),
)


def delete_sql(database, table, column, cutoff):
    if (database, table, column) not in TABLES:
        raise ValueError('Table is not disposable request telemetry')
    datetime.datetime.strptime(cutoff, '%Y-%m-%d %H:%M:%S')
    return (f'SET SESSION innodb_lock_wait_timeout=2; '
            f'DELETE FROM `{database}`.`{table}` WHERE `{column}` < \'{cutoff}\' '
            f'ORDER BY `{column}` LIMIT 5000; SELECT ROW_COUNT();')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--apply', action='store_true')
    parser.add_argument('--max-seconds', type=int, default=1200)
    args = parser.parse_args()
    if not args.apply:
        print('Use --apply to prune only request analytics older than 30 days')
        return
    lock = open('/run/lock/project-analytics-retention.lock', 'w')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        print('Retention already running')
        return
    cutoff = (datetime.datetime.now(datetime.timezone.utc) - datetime.timedelta(days=30)).strftime('%Y-%m-%d %H:%M:%S')
    deadline = time.monotonic() + args.max_seconds
    pending = list(TABLES)
    counts = {'.'.join(item[:2]): 0 for item in TABLES}
    batches = 0
    while pending and time.monotonic() < deadline:
        for item in pending[:]:
            if time.monotonic() >= deadline:
                break
            command = ['mysql', '--connect-timeout=5', '-NBe', delete_sql(*item, cutoff)]
            result = subprocess.run(command, capture_output=True, text=True, timeout=40, check=True)
            count = int(result.stdout.strip())
            counts['.'.join(item[:2])] += count
            batches += 1
            if count < 5000:
                pending.remove(item)
            if batches % 100 == 0:
                print(json.dumps({'cutoff_utc': cutoff, 'deleted': counts, 'batches': batches}), flush=True)
            time.sleep(0.1)
    print(json.dumps({'cutoff_utc': cutoff, 'deleted': counts, 'complete': not pending, 'pending': ['.'.join(item[:2]) for item in pending]}), flush=True)


if __name__ == '__main__':
    main()
