import importlib.util
from pathlib import Path
import tempfile
import unittest
import time
import datetime

spec = importlib.util.spec_from_file_location('cleanup', str(Path(__file__).parents[1] / 'cleanup.py'))
cleanup = importlib.util.module_from_spec(spec)
spec.loader.exec_module(cleanup)

class CleanupTest(unittest.TestCase):
    def test_only_expired_cache_files_are_removed_and_symlinks_are_ignored(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            now = int(time.time())
            expired = root / ('a' * 40)
            live = root / ('b' * 40)
            forever = root / ('c' * 40)
            invalid = root / ('d' * 40)
            expired.write_bytes(f'{now - 100:010d}'.encode() + b'expired')
            live.write_bytes(f'{now + 100:010d}'.encode() + b'live')
            forever.write_bytes(b'9999999999forever')
            invalid.write_bytes(b'not-a-cache-file')
            link = root / ('e' * 40)
            link.symlink_to(expired)
            dry = cleanup.prune_cache(root, now)
            self.assertEqual(dry['expired_files'], 1)
            self.assertTrue(expired.exists())
            real = cleanup.prune_cache(root, now, True)
            self.assertEqual(real['expired_files'], 1)
            self.assertFalse(expired.exists())
            self.assertTrue(live.exists())
            self.assertTrue(forever.exists())
            self.assertTrue(invalid.exists())
            self.assertTrue(link.is_symlink())

    def test_log_retention_preserves_recent_and_nonstandard_logs(self):
        with tempfile.TemporaryDirectory() as d:
            root = Path(d)
            for name in ['laravel-2026-01-01.log', 'laravel-2026-02-01.log', 'laravel.log', 'evidence.log']:
                (root / name).write_text('test')
            self.assertEqual(cleanup.prune_logs(root, datetime.date(2026, 2, 1), True), 1)
            self.assertTrue((root / 'laravel-2026-02-01.log').exists())
            self.assertTrue((root / 'laravel.log').exists())
            self.assertTrue((root / 'evidence.log').exists())

class AnalyticsScopeTest(unittest.TestCase):
    def test_only_disposable_analytics_tables_can_be_pruned(self):
        path = Path(__file__).parents[1] / 'analytics.py'
        spec = importlib.util.spec_from_file_location('analytics', str(path))
        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)
        sql = module.delete_sql('moviepicker', 'page_views', 'created_at', '2026-11-10 00:00:00')
        self.assertIn('LIMIT 5000', sql)
        self.assertIn('ORDER BY `created_at`', sql)
        with self.assertRaises(ValueError):
            module.delete_sql('vitals', 'cowrie_sessions', 'timestamp', '2026-11-10 00:00:00')
        with self.assertRaises(ValueError):
            module.delete_sql('moviepicker', 'page_views', 'created_at', "invalid timestamp")

unittest.main()
