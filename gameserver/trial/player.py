"""A scripted player: speaks enough of the game's protocol to log in, play, chat, and capture flags.

The messages are described in include/Protocol.h of BZFlag 2.4."""
import socket
import struct
import threading
import time

RED, GREEN, BLUE, OBSERVER = 1, 2, 3, 5
OWN_TEXT = 'The best team'
EVERYBODY = 254


class Player:
    def __init__(self, callsign, team, bzid='', port=5154):
        self.callsign, self.team = callsign, team
        self.chat, self.alive, self.lock = [], False, threading.Lock()
        self.texts = {}  # what everybody reads next to a callsign
        self.socket = socket.create_connection(('127.0.0.1', port))
        self.socket.sendall(b'BZFLAG\r\n\r\n')
        self.slot = self._read(9)[8]
        self._send(b'en', struct.pack('>Hh32s128s22s60s', 0, team, callsign.encode(), OWN_TEXT.encode(), bzid.encode(), b'2.4.30.trial'))
        threading.Thread(target=self._listen, daemon=True).start()
        self.wait_for('BZFlag server')

    def _read(self, size):
        data = b''
        while len(data) < size:
            part = self.socket.recv(size - len(data))
            if not part:
                raise ConnectionError
            data += part
        return data

    def _send(self, code, payload=b''):
        with self.lock:
            self.socket.sendall(struct.pack('>H', len(payload)) + code + payload)

    def _listen(self):
        try:
            while True:
                size, code = struct.unpack('>H2s', self._read(4))
                body = self._read(size)
                if code == b'mg':
                    self.chat.append(body[3:].split(b'\0')[0].decode(errors='replace'))
                elif code == b'rj':
                    self.chat.append('REJECTED: ' + body[2:].split(b'\0')[0].decode(errors='replace'))
                elif code == b'ap':
                    callsign, text = (field.split(b'\0')[0].decode() for field in struct.unpack('>32s128s', body[11:171]))
                    self.texts[callsign] = text
                    if body[0] == self.slot:
                        self.team = struct.unpack('>h', body[3:5])[0]
                elif code == b'al' and body[0] == self.slot:
                    self.alive = True
                elif code == b'kl' and body[0] == self.slot:
                    self.alive = False
                elif code == b'cf':
                    self.alive = False
                elif code == b'pi':
                    self._send(b'pi', body)
        except (ConnectionError, OSError):
            self.chat.append('DISCONNECTED')

    def has_read(self, text):
        return any(text in line for line in self.chat)

    def wait_for(self, text, seconds=20):
        end = time.time() + seconds
        while time.time() < end:
            if self.has_read(text):
                return
            time.sleep(.05)
        raise AssertionError(f'{self.callsign} never read "{text}", only:\n  ' + '\n  '.join(self.chat[-25:]))

    def say(self, text):
        self._send(b'mg', struct.pack('>B128s', EVERYBODY, text.encode()))

    def spawn(self):
        """Asks until the server lets the player in: right after a death it does not."""
        end = time.time() + 15
        while not self.alive:
            assert time.time() < end, f'{self.callsign} cannot spawn'
            self._send(b'al')
            time.sleep(.3)

    def capture(self, flag, base):
        self._send(b'gf', struct.pack('>H', flag))
        time.sleep(.3)
        self._send(b'cf', struct.pack('>H', base))

    def leave(self):
        self._send(b'ex')
        self.socket.close()
