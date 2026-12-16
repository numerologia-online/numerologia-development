#!/usr/bin/env python3
"""Scoped REG.RU release with byte-for-byte concurrency checks and rollback."""
import ftplib
import hashlib
import io
import os
import pathlib
import secrets
import ssl
import time
from urllib.request import Request, urlopen

HERE = pathlib.Path(__file__).parent
EXPECTED = {
    'private/core.php': 'd9bb8c15156daf376748851dd04892b17f795b8e113345235cad08250819d821',
    'private/referral-redemptions.php': 'dd37d8201121aa13c934bfaa45f1c121f4fac8656732bd9b37958e4f771d5f34',
    'private/wallet-real-worker.php': '7b852a8ad777e520e244c86bf4038e9f37fd41e9030082786ef7854a61ca3853',
    'web/moment/owner-situation.php': '26c6f710cd321bcdfbe3b9cf18cd2fc2b4ab2be3ca549a68be06bb5afbf2deb1',
    'web/index.html': 'c9e1a9927e7ce1d0872db090832a97f12fcf7aa1bca92d93d0c0736d7f8b6d2a',
}
ORDER = ['private/ariel-sales.php', 'private/wallet-real-worker.php',
         'private/core.php', 'private/referral-redemptions.php',
         'web/moment/owner-situation.php', 'web/index.html']
ORIGIN = 'https://' + 'нумерология-онлайн.рф'.encode('idna').decode()


def sha(data):
    return hashlib.sha256(data).hexdigest()


with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=45) as ftp:
    ftp.connect('server172.hosting.reg.ru', 21)
    ftp.login(os.environ['REG_FTP_USER'], os.environ['REG_FTP_PASSWORD'])
    ftp.prot_p()
    ftp.set_pasv(True)
    home = ftp.pwd().rstrip('/')
    web = home + '/www/xn--c1adkkdfjbp1a4l.online/'
    private = home + '/private/numi-account-20261031/'
    stamp = os.environ['GITHUB_RUN_ID'] + '-' + os.environ.get('GITHUB_RUN_ATTEMPT', '1')
    backup = home + '/private/numi-ariel-release-backup-' + stamp

    def path(name):
        root, rest = name.split('/', 1)
        return (web if root == 'web' else private) + rest

    def read(remote):
        data = io.BytesIO()
        ftp.retrbinary('RETR ' + remote, data.write)
        return data.getvalue()

    def put(remote, data):
        ftp.storbinary('STOR ' + remote, io.BytesIO(data))

    old = {}
    for name, digest in EXPECTED.items():
        old[name] = read(path(name))
        if sha(old[name]) != digest:
            raise RuntimeError('CONCURRENT_EDIT_' + name.replace('/', '_'))
    try:
        read(path('private/ariel-sales.php'))
    except ftplib.error_perm as error:
        if not str(error).startswith('550'):
            raise
    else:
        raise RuntimeError('ARIEL_MODULE_ALREADY_EXISTS')

    new = {name: (HERE / name).read_bytes() for name in ORDER}
    for name in ORDER:
        if not new[name] or (name.endswith('.php') and not new[name].startswith(b'<?php')):
            raise RuntimeError('INVALID_RELEASE_FILE_' + name.replace('/', '_'))
    ftp.mkd(backup)
    for name, data in old.items():
        put(backup + '/' + name.replace('/', '__') + '.bak', data)

    staged = {}
    changed = []
    migration_path = None
    public = False
    try:
        for name in ORDER:
            staged[name] = path(name) + '.stage-' + stamp
            put(staged[name], new[name])
            if sha(read(staged[name])) != sha(new[name]):
                raise RuntimeError('STAGE_VERIFY_' + name.replace('/', '_'))
        for name in ORDER:
            if name in EXPECTED and read(path(name)) != old[name]:
                raise RuntimeError('CONCURRENT_EDIT_' + name.replace('/', '_'))

        for name in ORDER[:4]:
            ftp.rename(staged[name], path(name))
            changed.append(name)
            if read(path(name)) != new[name]:
                raise RuntimeError('PRIVATE_VERIFY_' + name.replace('/', '_'))

        # Create schema through the actual production PDO connection before opening
        # the card. The one-time token and filename are never printed or retained.
        token = secrets.token_hex(24)
        migration_path = web + 'moment/.ariel-migration-' + secrets.token_hex(16) + '.php'
        migration = ("<?php\ndeclare(strict_types=1);\n"
                     "if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!hash_equals('" + token +
                     "',(string)($_SERVER['HTTP_X_ARIEL_TOKEN']??''))){http_response_code(404);exit;}\n"
                     "require dirname(__DIR__,3).'/private/numi-account-20261031/core.php';\n"
                     "require dirname(__DIR__,3).'/private/numi-account-20261031/ariel-sales.php';\n"
                     "arielSchema(naDB());echo 'ARIEL_SCHEMA_OK';\n").encode()
        put(migration_path, migration)
        url = ORIGIN + '/moment/' + migration_path.rsplit('/', 1)[1]
        request = Request(url, data=b'', headers={'X-Ariel-Token': token})
        with urlopen(request, timeout=30) as response:
            if response.read(100) != b'ARIEL_SCHEMA_OK':
                raise RuntimeError('SCHEMA_MIGRATION_FAILED')
        ftp.delete(migration_path)
        migration_path = None
        print('ARIEL_SCHEMA_VERIFIED', flush=True)

        for name in ORDER[4:]:
            ftp.rename(staged[name], path(name))
            changed.append(name)
            public = True
            if read(path(name)) != new[name]:
                raise RuntimeError('PUBLIC_VERIFY_' + name.replace('/', '_'))

        with urlopen(Request(ORIGIN + '/moment/owner-situation.php?check=1&v=' + stamp,
                             headers={'Cache-Control': 'no-cache'}), timeout=30) as response:
            import json
            result = json.load(response)
            if result.get('ok') is not True or result.get('available') is not True:
                raise RuntimeError('PUBLIC_GATE_CHECK_FAILED')
        with urlopen(Request(ORIGIN + '/?ariel_release=' + stamp,
                             headers={'Cache-Control': 'no-cache'}), timeout=30) as response:
            html = response.read(2000000)
            if b'owner-situation-entry' not in html or b'd?.owner===true' in html:
                raise RuntimeError('HOMEPAGE_CARD_CHECK_FAILED')
        print('ARIEL_PUBLIC_REG_RU_VERIFIED', flush=True)
    except BaseException:
        # Restore the public entry points first. Keep any already fulfilled paid
        # orders, their fiscal worker label and private module intact.
        for name in reversed(changed):
            if name.startswith('web/'):
                restore = path(name) + '.restore-' + stamp
                put(restore, old[name])
                ftp.rename(restore, path(name))
                assert read(path(name)) == old[name]
        if not public:
            for name in reversed(changed):
                if name.startswith('private/') and name in old:
                    restore = path(name) + '.restore-' + stamp
                    put(restore, old[name])
                    ftp.rename(restore, path(name))
            if 'private/ariel-sales.php' in changed:
                ftp.delete(path('private/ariel-sales.php'))
        raise
    finally:
        if migration_path:
            try:
                ftp.delete(migration_path)
            except ftplib.error_perm:
                pass
        for staged_path in staged.values():
            try:
                ftp.delete(staged_path)
            except ftplib.error_perm:
                pass
