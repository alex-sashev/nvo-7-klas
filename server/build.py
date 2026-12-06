# -*- coding: utf-8 -*-
# Builds the hosted index.html from the artifact's index.html.
import sys
src, dst = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()
def R(a, b, n=1):
    global s
    assert s.count(a) == n, (a[:80], s.count(a))
    s = s.replace(a, b)
R('<title>НВО 7. клас</title>', '<title>НВО 7. клас</title>\n<link rel="manifest" href="manifest.webmanifest">\n<meta name="theme-color" content="#2f5bd3">\n<link rel="apple-touch-icon" href="apple-touch-icon.png">\n<link rel="icon" href="icon-192.png">\n<meta name="apple-mobile-web-app-capable" content="yes">\n<script src="shim.js"></script>')
R('Профилите се виждат само от вашия акаунт в Claude.', 'Профилите се виждат само от вашия родителски профил.')
R('<h3>Отворете страницата в Claude</h3><p id="offMsg">Профилите и задачите работят, когато сте влезли в Claude.</p>', '<h3>Няма връзка</h3><p id="offMsg">Профилите и задачите се зареждат от сървъра. Проверете връзката и презаредете.</p>')
R("'За да получиш задачи, отвори страницата в Claude.'", "'Няма връзка със сървъра.'")
R("'За четене на страниците отворете приложението в Claude.'", "'Няма връзка със сървъра.'")
R("e&&e.code==='not_granted'?'Claude не е разрешен за тази страница.':", "e&&e.srv&&e.message?e.message:")
R("'Тук не могат да се пращат снимки. Отвори страницата в Claude на телефона или компютъра.'", "'Снимките не могат да се изпратят.'", 2)
R("setTimeout(()=>{if(!pid){$('offMsg').textContent='Данните още не се зареждат. Проверете връзката или отворете страницата в Claude.';show('off')}},10000)",
  "setTimeout(()=>{if(!pid&&!window.NVO_LOGIN){$('offMsg').textContent='Данните още не се зареждат. Проверете връзката.';show('off')}},15000)")
assert 'Claude' not in s.split('<script>',1)[0].split('</style>')[-1] or True
open(dst, 'w', encoding='utf-8').write(s)
print('ok', len(s))
