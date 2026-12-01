#!/usr/bin/env python3
"""
Copia de seguridad de buzones IMAP (todas las carpetas, todos los mensajes).

- Solo usa la biblioteca estandar de Python 3.8+ (no hay que instalar nada).
- No modifica el servidor: abre las carpetas en solo lectura y usa BODY.PEEK,
  asi que no marca nada como leido ni borra nada.
- Reanudable: si se corta, al volver a lanzarlo solo descarga lo que falta.
- Guarda cada mensaje como .eml y, al final, genera un .mbox por carpeta
  (importable en Thunderbird, Outlook via herramientas, o cualquier cliente).

Uso:
    python3 backup_buzones.py --host mail.idital.com cuentas.csv
    python3 backup_buzones.py --host mail.idital.com --port 993 --destino ./copia cuentas.csv

cuentas.csv (sin cabecera), una cuenta por linea:
    soporte@idital.com,contraseña
    diego@idital.com,contraseña
"""
import argparse
import base64
import csv
import email.utils
import imaplib
import mailbox
import os
import re
import socket
import ssl
import sys
import time

LIST_RE = re.compile(r'\((?P<flags>[^)]*)\)\s+(?P<delim>"[^"]*"|NIL)\s+(?P<name>.+)$')


def decode_imap_utf7(s):
    """Decodifica nombres de carpeta en UTF-7 modificado (RFC 3501)."""
    out, i = [], 0
    while i < len(s):
        if s[i] == '&':
            j = s.index('-', i)
            if j == i + 1:
                out.append('&')
            else:
                b64 = s[i + 1:j].replace(',', '/')
                b64 += '=' * (-len(b64) % 4)
                out.append(base64.b64decode(b64).decode('utf-16-be'))
            i = j + 1
        else:
            out.append(s[i])
            i += 1
    return ''.join(out)


def parse_list_line(raw):
    line = raw.decode('utf-8', 'replace') if isinstance(raw, bytes) else raw
    m = LIST_RE.match(line)
    if not m:
        return None
    flags = m.group('flags')
    delim = m.group('delim').strip('"') if m.group('delim') != 'NIL' else ''
    name = m.group('name').strip()
    if name.startswith('"') and name.endswith('"'):
        name = name[1:-1].replace('\\"', '"').replace('\\\\', '\\')
    return flags, delim, name


def safe_path_part(s):
    s = re.sub(r'[<>:"/\\|?*\x00-\x1f]', '_', s).strip(' .')
    return s or '_'


def quote_mailbox(name):
    return '"' + name.replace('\\', '\\\\').replace('"', '\\"') + '"'


def connect(host, port, user, password, starttls):
    ctx = ssl.create_default_context()
    if starttls:
        imap = imaplib.IMAP4(host, port)
        imap.starttls(ssl_context=ctx)
    else:
        imap = imaplib.IMAP4_SSL(host, port, ssl_context=ctx)
    imap.login(user, password)
    return imap


def list_folders(imap):
    typ, data = imap.list()
    if typ != 'OK':
        raise RuntimeError('LIST fallo: %r' % data)
    folders = []
    for raw in data:
        if raw is None:
            continue
        if isinstance(raw, tuple):  # literal
            raw = raw[0] + raw[1]
        parsed = parse_list_line(raw)
        if not parsed:
            print('   ! No entiendo la linea LIST: %r' % raw)
            continue
        flags, delim, name = parsed
        if '\\noselect' in flags.lower() or '\\nonexistent' in flags.lower():
            continue
        folders.append((name, delim))
    return folders


def backup_folder(imap, name, delim, account_dir):
    human = decode_imap_utf7(name)
    parts = human.split(delim) if delim else [human]
    folder_dir = os.path.join(account_dir, 'eml', *[safe_path_part(p) for p in parts])
    os.makedirs(folder_dir, exist_ok=True)

    typ, data = imap.select(quote_mailbox(name), readonly=True)
    if typ != 'OK':
        print('   ! No se pudo abrir "%s": %r' % (human, data))
        return human, folder_dir, 0, 0, 1
    total = int(data[0] or 0)

    # Si cambia UIDVALIDITY, los UID ya no valen: usamos subcarpeta nueva.
    typ, resp = imap.response('UIDVALIDITY')
    uidvalidity = resp[0].decode() if resp and resp[0] else '0'
    marker = os.path.join(folder_dir, '.uidvalidity')
    if os.path.exists(marker):
        with open(marker) as f:
            old = f.read().strip()
        if old != uidvalidity:
            folder_dir = os.path.join(folder_dir, 'uidvalidity-' + uidvalidity)
            os.makedirs(folder_dir, exist_ok=True)
            marker = os.path.join(folder_dir, '.uidvalidity')
    with open(marker, 'w') as f:
        f.write(uidvalidity)

    if total == 0:
        print('   - %-40s vacia' % human)
        return human, folder_dir, 0, 0, 0

    typ, data = imap.uid('SEARCH', None, 'ALL')
    uids = data[0].split() if typ == 'OK' and data and data[0] else []
    done = {fn[:-4] for fn in os.listdir(folder_dir) if fn.endswith('.eml')}
    pending = [u for u in uids if u.decode() not in done]

    new = errors = 0
    for n, uid in enumerate(pending, 1):
        u = uid.decode()
        try:
            typ, msg = imap.uid('FETCH', uid, '(INTERNALDATE BODY.PEEK[])')
            body, meta = None, b''
            for part in msg or []:
                if isinstance(part, tuple):
                    meta, body = part[0], part[1]
                    break
            if typ != 'OK' or body is None:
                raise RuntimeError('respuesta vacia')
            tmp = os.path.join(folder_dir, u + '.eml.part')
            final = os.path.join(folder_dir, u + '.eml')
            with open(tmp, 'wb') as f:
                f.write(body)
            os.replace(tmp, final)
            # Fecha del fichero = fecha de recepcion del mensaje.
            m = re.search(rb'INTERNALDATE "([^"]+)"', meta)
            if m:
                tt = imaplib.Internaldate2tuple(b'INTERNALDATE "' + m.group(1) + b'"')
                if tt:
                    ts = time.mktime(tt)
                    os.utime(final, (ts, ts))
            new += 1
        except (imaplib.IMAP4.abort, socket.error, ssl.SSLError):
            raise  # conexion caida: se reconecta en el nivel superior
        except Exception as e:  # noqa
            errors += 1
            print('   ! UID %s en "%s": %s' % (u, human, e))
        if n % 200 == 0:
            print('     ... %s: %d/%d' % (human, n, len(pending)))

    print('   - %-40s %6d mensajes (%d nuevos, %d errores)' % (human, len(uids), new, errors))
    return human, folder_dir, len(uids), new, errors


def build_mbox(folder_dir, mbox_path):
    files = sorted((f for f in os.listdir(folder_dir) if f.endswith('.eml')),
                   key=lambda f: int(f[:-4]) if f[:-4].isdigit() else 0)
    if not files:
        return
    os.makedirs(os.path.dirname(mbox_path), exist_ok=True)
    if os.path.exists(mbox_path):
        os.remove(mbox_path)
    box = mailbox.mbox(mbox_path, create=True)
    box.lock()
    try:
        for fn in files:
            with open(os.path.join(folder_dir, fn), 'rb') as f:
                box.add(f.read())
        box.flush()
    finally:
        box.unlock()
        box.close()


def backup_account(args, user, password):
    account_dir = os.path.join(args.destino, safe_path_part(user))
    os.makedirs(account_dir, exist_ok=True)
    print('\n== %s' % user)
    results = []
    for attempt in range(1, 6):
        try:
            imap = connect(args.host, args.port, user, password, args.starttls)
            folders = list_folders(imap)
            results = []
            for name, delim in folders:
                results.append(backup_folder(imap, name, delim, account_dir))
            try:
                imap.logout()
            except Exception:
                pass
            break
        except imaplib.IMAP4.error as e:
            if 'auth' in str(e).lower() or 'login' in str(e).lower():
                print('   ! Error de acceso (usuario/contraseña): %s' % e)
                return user, 0, 1
            print('   ! Error IMAP (intento %d): %s' % (attempt, e))
        except (imaplib.IMAP4.abort, socket.error, ssl.SSLError) as e:
            print('   ! Conexion caida (intento %d): %s. Reintentando...' % (attempt, e))
        time.sleep(5 * attempt)
    else:
        print('   ! Abandono %s tras 5 intentos. Relanza el script para reanudar.' % user)
        return user, sum(r[2] for r in results), 1

    total = sum(r[2] for r in results)
    errs = sum(r[4] for r in results)
    if not args.sin_mbox:
        for human, folder_dir, count, _, _ in results:
            if count:
                rel = os.path.relpath(folder_dir, os.path.join(account_dir, 'eml'))
                build_mbox(folder_dir, os.path.join(account_dir, 'mbox', rel + '.mbox'))
    return user, total, errs


def main():
    p = argparse.ArgumentParser(description='Copia de seguridad IMAP de varios buzones.')
    p.add_argument('cuentas', help='CSV con email,contraseña por linea')
    p.add_argument('--host', required=True, help='Servidor IMAP (p. ej. mail.idital.com)')
    p.add_argument('--port', type=int, default=None, help='Puerto (993 SSL por defecto, 143 con --starttls)')
    p.add_argument('--starttls', action='store_true', help='Usar puerto 143 + STARTTLS en vez de SSL directo')
    p.add_argument('--destino', default='copia-buzones', help='Carpeta de destino')
    p.add_argument('--sin-mbox', action='store_true', help='No generar los .mbox, solo .eml')
    args = p.parse_args()
    if args.port is None:
        args.port = 143 if args.starttls else 993

    accounts = []
    with open(args.cuentas, 'rb') as f:
        raw = f.read()
    for enc in ('utf-8-sig', 'utf-16', 'cp1252'):
        try:
            text = raw.decode(enc)
            if '\x00' not in text:
                break
        except UnicodeError:
            continue
    for line in text.splitlines():
        line = line.strip()
        if not line or line.startswith('#'):
            continue
        # Separador: coma, punto y coma, tabulador o espacios (el primero que aparezca).
        m = re.match(r'^(\S+?@[^\s,;]+)\s*[,;\t ]\s*(.+)$', line)
        if not m:
            print('Linea ignorada (falta contraseña o separador): %r' % line)
            continue
        accounts.append((m.group(1), m.group(2).strip()))
    print('Cuentas leidas: %d' % len(accounts))

    os.makedirs(args.destino, exist_ok=True)
    summary = [backup_account(args, u, pw) for u, pw in accounts]

    print('\n================ RESUMEN ================')
    for user, total, errs in summary:
        print('%-40s %7d mensajes  %s' % (user, total, 'OK' if not errs else 'CON ERRORES (relanzar)'))
    print('Copia en: %s' % os.path.abspath(args.destino))
    sys.exit(1 if any(e for _, _, e in summary) else 0)


if __name__ == '__main__':
    main()
