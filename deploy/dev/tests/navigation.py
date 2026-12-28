"""Check the main menu independently of each page's layout."""
from html.parser import HTMLParser
from pathlib import Path
import unittest
import subprocess

PUBLIC = Path(__file__).resolve().parents[3] / 'public'
MENU = [
    ('Home', '/'),
    ('Forecasts', '/forecasts/'),
    ('Rainfall', '/rainfall/'),
    ('Graphs', '/graphs/'),
    ('Download', '/download/'),
    ('About', '/about/'),
]


class SiteMenu(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []
        self.current = []
        self.in_menu = False
        self.link = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'nav':
            self.in_menu = attrs.get('aria-label') == 'Site'
        if self.in_menu and tag == 'a':
            self.link = attrs['href']
            self.label = ''
            if attrs.get('aria-current') == 'page':
                self.current.append(self.link)

    def handle_data(self, data):
        if self.link is not None:
            self.label += data

    def handle_endtag(self, tag):
        if tag == 'a' and self.link is not None:
            self.links.append((self.label.strip(), self.link))
            self.link = None
        if tag == 'nav':
            self.in_menu = False


class NavigationTest(unittest.TestCase):
    def test_site_menu(self):
        for url in [path for _, path in MENU if path.startswith('/')] + ['/api/']:
            with self.subTest(url=url):
                page = PUBLIC / url.strip('/') / ('index.php' if url in ('/api/', '/download/') else 'index.html')
                menu = SiteMenu()
                menu.feed(page.read_text(encoding='utf-8'))
                self.assertEqual(menu.links, MENU)
                self.assertEqual(menu.current, [] if url == '/api/' else [url])
                self.assertNotIn('href="/analysis/', page.read_text())
                if url == '/download/':
                    rendered = subprocess.check_output(['php', str(page)], text=True)
                    for station in ['rm', 'elsenburg']:
                        self.assertIn(f'href="/api/#{station}">Data API</a>', rendered)


if __name__ == '__main__':
    unittest.main()
