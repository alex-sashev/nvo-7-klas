# -*- coding: utf-8 -*-
# Local stand-in for api.php (same actions, in memory) to test the hosted UI without PHP.
import json, os, sys, secrets, time, re
from http.server import ThreadingHTTPServer, SimpleHTTPRequestHandler
ROOT = sys.argv[1]; PORT = int(sys.argv[2])
users = {}; sessions = {}; docs = {}; rev = {}
n = [0]
def ai_json(p, imgs):
    if 'На снимката е страница' in p:
        return {'tasks': [{'key': '2.1', 'page': 50, 'text': 'Реши 3x=12', 'options': []}], 'answers': [{'key': '2.1', 'answer': '4'}]}
    if 'Провери САМО задачи' in p:
        return {'results': [{'n': 2, 'status': 'вярно', 'found': '3', 'feedback': 'Добре.', 'explanation': '2x=6, x=3'}, {'n': 4, 'status': 'частично', 'found': '...', 'feedback': 'Почти.', 'explanation': '...'}], 'summary': 'Добра работа.', 'weak': 'уравнения'}
    n[0] += 1
    return {'topic': 'Тест тема %d' % n[0], 'tasks': [
        {'n': 1, 'kind': 'Избираем отговор', 'text': 'Колко е 2+2?', 'options': ['А) 3', 'Б) 4', 'В) 5', 'Г) 6'], 'answer': 'Б'},
        {'n': 2, 'kind': 'Кратък отговор', 'text': 'Реши 2x=6', 'options': [], 'answer': '3'},
        {'n': 3, 'kind': 'Избираем отговор', 'text': 'Кой е автор на „Хайдути“?', 'options': ['А) Ботев', 'Б) Вазов', 'В) Йовков', 'Г) Пелин'], 'answer': 'А'},
        {'n': 4, 'kind': 'Разширен отговор', 'text': 'Напиши 3 изречения.', 'options': [], 'answer': '...', 'long': True}]}
class H(SimpleHTTPRequestHandler):
    def __init__(s, *a, **k): super().__init__(*a, directory=ROOT, **k)
    def log_message(s, *a): pass
    def out(s, v, code=200, cookie=None):
        b = json.dumps(v, ensure_ascii=False).encode()
        s.send_response(code); s.send_header('Content-Type', 'application/json'); s.send_header('Content-Length', str(len(b)))
        if cookie is not None: s.send_header('Set-Cookie', 'nvo_s=%s; Path=/; HttpOnly; SameSite=Lax' % cookie)
        s.end_headers(); s.wfile.write(b)
    def do_POST(s):
        if not s.path.startswith('/api.php') or s.headers.get('X-NVO') != '1': return s.out({'error': 'bad_request'}, 400)
        d = json.loads(s.rfile.read(int(s.headers.get('Content-Length', 0))) or b'{}'); a = d.get('a')
        ck = dict(x.strip().split('=', 1) for x in (s.headers.get('Cookie') or '').split(';') if '=' in x)
        u = sessions.get(ck.get('nvo_s', ''))
        if a == 'me': return s.out(users[u] if u else {'uid': None})
        if a in ('register', 'login'):
            e = d.get('email', '').lower()
            if a == 'register':
                if d.get('invite') != 'test': return s.out({'error': 'bad_invite', 'message': 'Грешен код за покана.'}, 403)
                uid = 'u' + secrets.token_hex(7); users[uid] = {'uid': uid, 'email': e, 'admin': not users, 'pass': d.get('pass')}
            else:
                uid = next((k for k, v in users.items() if v['email'] == e and v['pass'] == d.get('pass')), None)
                if not uid: return s.out({'error': 'bad_login', 'message': 'Грешен имейл или парола.'}, 401)
            t = secrets.token_hex(16); sessions[t] = uid
            return s.out({k: v for k, v in users[uid].items() if k != 'pass'}, cookie=t)
        if a == 'logout': return s.out({'ok': True}, cookie='')
        if not u: return s.out({'error': 'auth'}, 401)
        base = 'data/users/' + u; p = d.get('path', '')
        if a not in ('rev', 'ai', 'admin_get', 'admin_set') and not (p == base or p.startswith(base + '/')): return s.out({'error': 'permission-denied'}, 403)
        if a == 'rev': return s.out({'rev': rev.get(u, 0)})
        if a == 'list':
            ds = [{'id': k[len(p) + 1:], 'data': v} for k, v in docs.items() if k.rsplit('/', 1)[0] == p]
            if d.get('orderBy'): ds.sort(key=lambda x: str(x['data'].get(d['orderBy'], '')), reverse=d.get('dir') == 'desc')
            if d.get('limit'): ds = ds[:d['limit']]
            return s.out({'rev': rev.get(u, 0), 'docs': ds})
        if a in ('set', 'update', 'del'):
            if a == 'set': docs[p] = d['data']
            elif a == 'update':
                if p not in docs: return s.out({'error': 'not-found'}, 404)
                docs[p] = {**docs[p], **d['data']}
            else: docs.pop(p, None)
            rev[u] = rev.get(u, 0) + 1; return s.out({'rev': rev[u]})
        if a == 'ai':
            time.sleep(0.5)
            if d.get('mode') == 'chat': return s.out({'text': 'Тестов отговор от сървъра.'})
            return s.out({'value': ai_json(d.get('prompt', ''), d.get('images', []))})
        if a == 'admin_get': return s.out({'has_key': False, 'key_hint': '', 'invite': 'test', 'daily_ai': 150, 'usage': []})
        if a == 'admin_set': return s.out({'ok': True})
        s.out({'error': 'unknown_action'}, 404)
ThreadingHTTPServer(('127.0.0.1', PORT), H).serve_forever()
