"""Stands in for the public login service of BZFlag. The token of a test player is their BZID."""
import http.server
import urllib.parse


class LoginServer(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        self.answer(urllib.parse.urlsplit(self.path).query)

    def do_POST(self):
        self.answer(self.rfile.read(int(self.headers.get('Content-Length', 0))).decode())

    def answer(self, query):
        lines = []
        for login in ''.join(urllib.parse.parse_qs(query).get('checktokens', [])).splitlines():
            player, _, token = login.partition('=')
            callsign = player.split('@')[0]
            if token.isdigit():
                lines += [f'TOKGOOD: {callsign}', f'BZID: {token} {callsign}']
            elif callsign:
                lines.append(f'UNK: {callsign}')
        body = ('\n'.join(lines or ['MSG: ok']) + '\n').encode()
        self.send_response(200)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *_):
        pass


if __name__ == '__main__':
    http.server.ThreadingHTTPServer(('127.0.0.1', 8001), LoginServer).serve_forever()
