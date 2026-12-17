"""Test WEB-010 locally with Python 3, OpenSSL CLI and the project's PHP."""
import base64
import os
import secrets
import socket
import ssl
import subprocess
import tempfile
import time
from concurrent.futures import ThreadPoolExecutor
from email import policy
from email.parser import BytesParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PHP = r"""
require 'final-api/app/common/mail.php';
try {
    send_mail(getenv('TEST_TO'), getenv('TEST_SUBJECT'), getenv('TEST_BODY'));
    echo 'accepted';
} catch (MailFailure $error) {
    echo $error->getMessage();
}
"""


def check(condition, label):
    if not condition:
        raise AssertionError(label)


def invoke(config, expected, ca):
    env = {k: v for k, v in os.environ.items() if not k.startswith('SMTP_')}
    env.update(config)
    result = subprocess.run(
        ['php', '-d', 'openssl.cafile=' + str(ca), '-d', 'display_errors=1',
         '-d', 'log_errors=1', '-d', 'error_log=php://stderr', '-r', PHP],
        cwd=ROOT, env=env, capture_output=True, timeout=8,
    )
    # No raw transcript or exception details, including on failure.
    check(result.returncode == 0 and not result.stderr and result.stdout == expected.encode(),
          'Unexpected output or PHP log for ' + expected)


def serve(listener, tls, case, config):
    conn, _ = listener.accept()
    conn.settimeout(5)
    with conn:
        if case == 'timeout':
            time.sleep(2)
            return

        def reply(line):
            stream.write(line + b'\r\n')

        def expect(prefix):
            check(stream.readline().startswith(prefix), 'SMTP sequence')

        if config['SMTP_ENCRYPTION'] == 'starttls':
            with conn.makefile('rwb', buffering=0) as stream:
                reply(b'220 localhost')
                expect(b'EHLO ')
                reply(b'250-localhost\r\n250 STARTTLS')
                expect(b'STARTTLS')
                reply(b'220 ready')
        try:
            secure = tls.wrap_socket(conn, server_side=True)
        except ssl.SSLError:
            if case == 'untrusted':
                return
            raise
        with secure, secure.makefile('rwb', buffering=0) as stream:
            if config['SMTP_ENCRYPTION'] == 'smtps':
                reply(b'220 localhost')
            expect(b'EHLO ')
            reply(b'250-localhost\r\n250 AUTH LOGIN')
            expect(b'AUTH LOGIN')
            reply(b'334 VXNlcm5hbWU6')
            check(base64.b64decode(stream.readline()) == config['SMTP_USERNAME'].encode(), 'AUTH mismatch')
            reply(b'334 UGFzc3dvcmQ6')
            check(base64.b64decode(stream.readline()) == config['SMTP_PASSWORD'].encode(), 'AUTH mismatch')
            if case == 'auth':
                reply(b'535 private-server-detail')
            else:
                reply(b'235 accepted')
                expect(b'MAIL FROM:')
                reply(b'250 ok')
                expect(b'RCPT TO:')
                reply(b'250 ok')
                expect(b'DATA')
                reply(b'354 go')
                data = bytearray()
                while (line := stream.readline()) != b'.\r\n':
                    check(bool(line) and len(data) < 65536, 'incomplete DATA')
                    data.extend(line)
                msg = BytesParser(policy=policy.default).parsebytes(data)
                check(str(msg['Subject']) == config['TEST_SUBJECT'], 'subject mismatch')
                check(msg.get_content().rstrip() == config['TEST_BODY'], 'body mismatch')
                reply(b'554 private-server-detail' if case == 'reject' else b'250 queued')
            if stream.readline().startswith(b'QUIT'):
                reply(b'221 bye')


def run(folder):
    cert, key = folder / 'cert.pem', folder / 'key.pem'
    subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes',
                    '-days', '1', '-subj', '/CN=localhost', '-addext', 'subjectAltName=IP:127.0.0.1',
                    '-keyout', key, '-out', cert], capture_output=True, check=True)
    other_ca = folder / 'other.pem'
    subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes',
                    '-days', '1', '-subj', '/CN=other', '-keyout', folder / 'other.key',
                    '-out', other_ca], capture_output=True, check=True)
    tls = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    tls.load_cert_chain(cert, key)
    config = dict(SMTP_HOST='127.0.0.1', SMTP_PORT='1', SMTP_ENCRYPTION='smtps',
                  SMTP_USERNAME=secrets.token_hex(), SMTP_PASSWORD=secrets.token_hex(),
                  SMTP_FROM='sender@example.invalid', SMTP_TIMEOUT='1',
                  TEST_TO='reader@example.invalid', TEST_SUBJECT='Thư viện – kiểm thử',
                  TEST_BODY='Kiểm tra tiếng Việt ' + secrets.token_hex())
    for k in config:
        if k.startswith('SMTP_'):
            invoke({i: v for i, v in config.items() if i != k}, 'mail_invalid_config', cert)
    for k, v in [('SMTP_PORT', '65536'), ('SMTP_TIMEOUT', '0'), ('SMTP_ENCRYPTION', 'none'),
                 ('SMTP_HOST', 'bad;host'), ('SMTP_FROM', 'a@example.invalid\r\nBcc: b')]:
        invoke({**config, k: v}, 'mail_invalid_config', cert)
    for k, v in [('TEST_TO', 'bad'), ('TEST_TO', 'a@example.invalid\nBcc: b'),
                 ('TEST_SUBJECT', 'bad\r\nCc: b')]:
        invoke({**config, k: v}, 'mail_invalid_message', cert)
    print('PASS configuration and header validation')
    for case in ['refused', 'timeout', 'untrusted', 'auth', 'reject', 'smtps', 'starttls']:
        with socket.socket() as listener, ThreadPoolExecutor(1) as pool:
            listener.bind(('127.0.0.1', 0))
            listener.settimeout(5)
            config['SMTP_PORT'] = str(listener.getsockname()[1])
            config['SMTP_ENCRYPTION'] = 'starttls' if case == 'starttls' else 'smtps'
            if case != 'refused':
                listener.listen()
                server = pool.submit(serve, listener, tls, case, config)
            expected = 'accepted' if case in ('smtps', 'starttls') else 'mail_transport_failed'
            start = time.monotonic()
            invoke(config, expected, other_ca if case == 'untrusted' else cert)
            if case == 'timeout':
                check(0.8 < time.monotonic() - start < 2, 'timeout mismatch')
            if case != 'refused':
                server.result()
            print('PASS', case)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as directory:
        run(Path(directory))
