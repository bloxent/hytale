"""A pretended Hytale server for a real node: its folders, the lines of its log and the commands the page sends, as guides and files of others show them.

It is not the game and holds nothing of it. Bob and Eve come by themselves, or whoever stands in guests.txt ("<id> <name>" on each line). A file "slow" makes it take that many seconds to stop. Everything it was told stands in told.txt.
"""
import datetime
import json
import os
import sys
import time

NOW = datetime.datetime.now(datetime.timezone.utc)
os.makedirs('logs', exist_ok=True)
LOG = open(NOW.strftime('logs/%Y-%m-%d_%H-%M-%S_server.log'), 'a', encoding='utf-8')
GUESTS = {'11111111-2222-3333-4444-555555555555': 'Bob', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee': 'Eve'}
if os.path.exists('guests.txt'):
    with open('guests.txt', encoding='utf-8') as lines:
        GUESTS = dict(one.split(None, 1) for one in lines.read().splitlines() if one.strip())


def out(by, text):
    line = datetime.datetime.now(datetime.timezone.utc).strftime('[%Y/%m/%d %H:%M:%S   INFO] ') + '[%s]'.rjust(23 - len(by)) % by + ' ' + text
    print(line, flush=True)
    print(line, file=LOG, flush=True)


def read(path, otherwise):
    try:
        with open(path, encoding='utf-8') as file:
            return json.load(file)
    except FileNotFoundError:
        return otherwise


def write(path, what):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'w', encoding='utf-8') as file:
        json.dump(what, file, indent=2)


out('HytaleServer', 'Starting HytaleServer')
config = read('config.json', {'Version': 3, 'ServerName': 'Hytale Server', 'MOTD': '', 'Password': '', 'MaxPlayers': 100, 'MaxViewRadius': 32, 'Defaults': {'World': 'default', 'GameMode': 'Adventure'}, 'Mods': {}})
rights = read('permissions.json', {'users': {}, 'groups': {}})
bans = read('bans.json', {'Version': 1, 'Bans': []})
if '--auth-mode' not in sys.argv and not os.path.exists('auth.enc'):
    out('ServerAuthManager', 'No server tokens configured. Use /auth login to authenticate.')
worlds = sorted(os.listdir('universe/worlds')) if os.path.isdir('universe/worlds') else []
if config['Defaults']['World'] not in worlds:
    worlds.append(config['Defaults']['World'])
open_worlds = {}
for name in worlds:
    at = 'universe/worlds/%s/config.json' % name
    one = read(at, {})
    one.setdefault('UUID', {'$binary': os.urandom(12).hex(), '$type': '04'})
    one.setdefault('Seed', int(time.time() * 1000))
    open_worlds[at] = one
for who, name in GUESTS.items():
    write('universe/players/%s.json' % who, {'Name': name})


def save():
    write('config.json', config)
    write('permissions.json', rights)
    write('bans.json', bans)
    for path, one in open_worlds.items():
        write(path, one)
        write(os.path.dirname(path) + '/chunks/0.0.region.bin', {'saved': time.time()})


save()
time.sleep(2)
out('HytaleServer', 'Hytale Server Booted! [Multiplayer] took 2sec')
for who, name in GUESTS.items():
    out('Universe|P', "Adding player '%s (%s)" % (name, who))
for line in sys.stdin:
    line = line.strip()
    with open('told.txt', 'a', encoding='utf-8') as file:
        file.write(line + '\n')
    words = line.lstrip('/').split(' ')
    if words[0] == 'stop':
        break
    if words[:2] == ['auth', 'login']:
        out('AbstractCommand', 'Or visit: https://oauth.accounts.hytale.com/oauth2/device/verify?user_code=ABCD2345')
    elif words[:2] == ['auth', 'persistence']:
        out('ServerAuthManager', 'Authentication successful')
    elif words[0] == 'whitelist' and words[1] in ('enable', 'disable'):
        config['RequireJoinPermission'] = words[1] == 'enable'
        write('config.json', config)
    elif words[:2] == ['perm', 'user']:
        key, act, who, what = ('groups', *words[3:6]) if words[2] == 'group' else ('permissions', *words[2:5])
        have = rights['users'].setdefault(who, {}).setdefault(key, [])
        have.append(what) if act == 'add' else have.remove(what)
        write('permissions.json', rights)
    elif words[0] in ('ban', 'unban'):
        bans['Bans'] = [one for one in bans['Bans'] if one['Target'] != words[1]]
        if words[0] == 'ban':
            bans['Bans'].append({'Target': words[1], 'By': '00000000-0000-0000-0000-000000000000', 'Timestamp': NOW.strftime('%Y-%m-%dT%H:%M:%SZ'), 'Reason': ' '.join(words[2:]) or 'No reason.'})
        write('bans.json', bans)
    elif words[0] == 'kick':
        out('Universe|P', "Removing player '%s' (%s)" % (words[1], next((who for who, name in GUESTS.items() if name == words[1]), '')))
if os.path.exists('slow'):
    with open('slow', encoding='utf-8') as file:
        time.sleep(float(file.read() or 0))
save()
out('HytaleServer', 'Shutting down')
