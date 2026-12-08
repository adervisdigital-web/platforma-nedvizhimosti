"""Тесты раскладки архива в tools/deploy.py:  py -3 -X utf8 tools/test_deploy.py"""
import os, sys, unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import deploy  # noqa: E402

SITE = '/var/www/u1/data/platforma/site'
PUB = '/var/www/u1/data/www/xn--80aa5afjdkos.com'


class Layout(unittest.TestCase):
    def test_without_public_everything_goes_to_site(self):
        base, arc = deploy.layout(SITE)
        self.assertEqual(base, SITE)
        self.assertEqual(arc('app/cli.php'), 'app/cli.php')
        self.assertEqual(arc('public/index.php'), 'public/index.php')

    def test_public_dir_outside_site(self):
        # Reg.ru: корень домена — отдельная папка ~/www/<домен>, site/public — ссылка на неё; tar через ссылку не пишет
        base, arc = deploy.layout(SITE + '/', PUB)
        self.assertEqual(base, '/var/www/u1/data')
        self.assertEqual(arc('app/cli.php'), 'platforma/site/app/cli.php')
        self.assertEqual(arc('public/assets/css/site.css'), 'www/xn--80aa5afjdkos.com/assets/css/site.css')
        self.assertEqual(arc('public/.htaccess'), 'www/xn--80aa5afjdkos.com/.htaccess')
        self.assertEqual(arc('publicity/x.txt'), 'platforma/site/publicity/x.txt', 'только папка public/, не префикс')

    def test_bad_public(self):
        with self.assertRaises(ValueError):
            deploy.layout(SITE, SITE + '/public')       # внутри сайта — параметр не нужен
        with self.assertRaises(ValueError):
            deploy.layout('/srv/site', '/home/x/www')   # общая папка — только корень диска
        with self.assertRaises(ValueError):
            deploy.layout(SITE, 'www/x')                # путь не абсолютный


class GitBashPath(unittest.TestCase):
    def test_detects_rewritten_path(self):
        # Git Bash превращает /opt/php/8.4/bin/php в «C:/Program Files/Git/opt/php/8.4/bin/php» при вызове py
        self.assertTrue(deploy.windows_path('C:/Program Files/Git/opt/php/8.4/bin/php'))
        self.assertTrue(deploy.windows_path('D:\\x'))
        self.assertFalse(deploy.windows_path('/opt/php/8.4/bin/php'))
        self.assertFalse(deploy.windows_path('php'))
        self.assertFalse(deploy.windows_path(None))


if __name__ == '__main__':
    unittest.main(verbosity=1)
