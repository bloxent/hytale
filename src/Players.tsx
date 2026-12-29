import { Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type List, type People } from './api';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, useWords, type Say } from './words';

const LISTS: List[] = ['allowed', 'admin', 'group', 'banned'];
const ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const NAME = /^[A-Za-z0-9_][A-Za-z0-9_-]{0,31}$/;
const ADMIN = 'hytale:Admin';
const EVERYBODY = 'hytale:Adventurer';
type Doing = { list: List | 'gate'; act: 'add' | 'drop'; id: string; name: string; group?: string };

/** The groups of the game have names of their own on the page; those somebody made keep theirs. */
const groupName = (t: Say, group: string) => {
    const word = t(`groups.${group.replace('hytale:', '')}`);
    return word.startsWith('groups.') ? group : word;
};

export function Players() {
    const { t, locale, problem } = useWords();
    const manages = useServerPermission('ext.hytale.admins');
    const files = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const says = useServerPermission('control.console');
    const query = useRead<People>('players', 'players', { every: 15_000 });
    const [list, setList] = useState<List>('allowed');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [typed, setTyped] = useState('');
    const [why, setWhy] = useState('');
    const [group, setGroup] = useState('');
    const [search, setSearch] = useState('');
    const [kick, setKick] = useState<{ id: string; name: string } | null>(null);
    const [forget, setForget] = useState(false);
    const [text, setText] = useState('');
    const [sign, setSign] = useState(false);
    const act = useChange((api) => api.send<{ how: 'done' | 'sent' | 'already' }>('post', 'players', { list: doing!.list, act: doing!.act, id: doing!.id, group: doing!.group, why: doing!.list === 'banned' && doing!.act === 'add' ? why : '' }), (data) => {
        toast.success(t(`players.${data.how}`));
        setDoing(null);
        setTyped('');
        setWhy('');
    });
    const out = useChange((api) => api.send('post', 'players/kick', { id: kick!.id }), () => { toast.success(t('players.kicked')); setKick(null); });
    const say = useChange((api) => api.send('post', 'players/say', { text: text.trim(), sign }), () => { toast.success(t('say.sent')); setText(''); });
    const keep = useChange<unknown, boolean>((api, on) => api.send('put', 'players/keep', { on }), () => toast.success(t('saved')));
    const clear = useChange((api) => api.send('post', 'players/forget'), () => { toast.success(t('players.forgotten')); setForget(false); });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    // While it runs the game is told through its console, else its files are changed.
    const may = (which: Doing['list']) => data.reads && (data.state === 'offline' ? files : running && says) && ((which !== 'admin' && which !== 'group') || manages) && !(data.old && (which === 'allowed' || which === 'gate'));
    const names = new Map(data.people.map((one) => [one.id, one.name]));
    const rights = new Map(data.rights.map((one) => [one.id, one]));
    const special = (id: string) => rights.get(id)?.groups.filter((one) => one !== ADMIN && one !== EVERYBODY) ?? [];
    const ids: Record<List, string[]> = {
        allowed: data.rights.filter((one) => one.joins).map((one) => one.id),
        admin: data.rights.filter((one) => one.groups.includes(ADMIN)).map((one) => one.id),
        group: data.rights.filter((one) => special(one.id).length > 0).map((one) => one.id),
        banned: data.banned.map((one) => one.id),
    };
    const inside = (which: List, id: string) => ids[which].includes(id);
    const ask = (next: Doing) => { act.reset(); setWhy(''); setDoing(next); };
    const wanted = search.trim().toLocaleLowerCase();
    const on = new Set(data.on.map((one) => one.id));
    const known = data.people.filter((one) => !on.has(one.id) && (!wanted || `${one.name} ${one.id}`.toLocaleLowerCase().includes(wanted)));
    const tags = (id: string) => <>{(['admin', 'allowed', 'banned'] as const).filter((which) => inside(which, id)).map((which) => <span key={which} className='hyta-tag'>{t(`players.is_${which}`)}</span>)}{special(id).map((one) => <span key={one} className='hyta-tag'><Name>{groupName(t, one)}</Name></span>)}</>;
    const buttons = (id: string, name: string) => (['allowed', 'admin', 'banned'] as const).filter((which) => may(which) && !inside(which, id) && (which !== 'allowed' || data.gate)).map((which) => <Small key={which} onClick={() => ask({ list: which, act: 'add', id, name })}>{t(`players.add_${which}`)}</Small>);
    const word = typed.trim();
    const byId = ID.test(word);
    const found = byId ? word.toLowerCase() : [...names].find(([, name]) => name.toLowerCase() === word.toLowerCase())?.[0];
    // A name nobody knows yet: only the running game can look up who that is, and only for these lists.
    const usable = !!found || (running && NAME.test(word) && (list === 'allowed' || list === 'banned'));
    const about = (id: string) => {
        const ban = list === 'banned' ? data.banned.find((one) => one.id === id) : undefined;
        return <><bdi dir='ltr'>{id}</bdi>{ban?.why && <><br /><Name>{ban.why}</Name></>}{ban?.at && <><br />{t('players.banned_at', { time: exactly(ban.at, locale) })}</>}{ban?.until && <><br />{t('players.until', { time: exactly(ban.until, locale) })}</>}</>;
    };
    return (
        <div className='hyta-stack'>
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t(data.state === 'offline' ? 'overview.off' : `state.${data.state}`)}</Quiet> : data.on.length === 0 ? <Quiet>{t(data.count === 0 ? 'overview.nobody' : 'overview.not_said')}</Quiet> : (
                    <ul className='hyta-rows'>
                        {data.on.map((one) => (
                            <Row key={one.id} tone='good' title={<><Name>{one.name}</Name>{tags(one.id)}</>} about={<>{t('players.since', { time: ago(one.since, locale) })}<br /><bdi dir='ltr'>{one.id}</bdi></>}>
                                {buttons(one.id, one.name)}
                                {says && <Small onClick={() => { out.reset(); setKick(one); }}>{t('players.kick')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {running && data.count === null && data.on.length > 0 && <Quiet>{t('players.maybe_more')}</Quiet>}
            </Card>

            {running && says && (
                <Card title={t('say.title')}>
                    <form className='hyta-stack' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
                        <Picks label={t('say.where')} value={sign ? 'sign' : 'chat'} onChange={(next) => setSign(next === 'sign')} options={[{ value: 'chat', label: t('say.chat') }, { value: 'sign', label: t('say.sign') }]} />
                        <div className='hyta-bar'>
                            <Input dir='auto' maxLength={200} aria-label={t('say.text')} placeholder={t('say.text')} value={text} onChange={(event) => setText(event.target.value)} />
                            <Button type='submit' isSecondary color='grey' className='hyta-text' disabled={!text.trim()} isLoading={say.isPending}>{t('say.send')}</Button>
                        </div>
                    </form>
                    <Quiet>{t('say.plain')}</Quiet>
                    {!!say.error && <p role='alert' className='hyta-wrong'>{problem(say.error)}</p>}
                </Card>
            )}

            <Card title={t('players.lists')}>
                {!data.reads ? <Quiet>{t('overview.no_files')}</Quiet> : (
                    <div className='hyta-stack'>
                        {data.old && <p className='hyta-wrong'>{t('checks.old_list')}</p>}
                        <Switch checked={data.gate} disabled={!may('gate')} onChange={(next) => ask({ list: 'gate', act: next ? 'add' : 'drop', id: '', name: '' })} label={t('players.gate')} />
                        <Quiet className='hyta-after'>{t(data.gate ? 'players.gate_on' : 'players.gate_off')}</Quiet>
                        <Picks label={t('players.lists')} value={list} onChange={setList} options={LISTS.map((one) => ({ value: one, label: `${t(`players.list_${one}`)} (${ids[one].length})` }))} />
                        <Quiet>{t(`players.about_${list}`)}</Quiet>
                        {ids[list].length === 0 ? <Quiet>{t(`players.none_${list}`)}</Quiet> : (
                            <ul className='hyta-rows'>
                                {ids[list].map((id) => (
                                    <Row key={id} title={<>{names.has(id) ? <Name>{names.get(id)}</Name> : t('players.unseen')}{list === 'group' && special(id).map((one) => <span key={one} className='hyta-tag'><Name>{groupName(t, one)}</Name></span>)}</>} about={about(id)}>
                                        {may(list) && (list === 'group' ? special(id).map((one) => <Small key={one} onClick={() => ask({ list, act: 'drop', id, name: names.get(id) ?? '', group: one })}>{t('players.leave', { name: groupName(t, one) })}</Small>) : <Small onClick={() => ask({ list, act: 'drop', id, name: names.get(id) ?? '' })}>{t(`players.drop_${list}`)}</Small>)}
                                    </Row>
                                ))}
                            </ul>
                        )}
                        {may(list) ? (
                            <form className='hyta-two' onSubmit={(event) => { event.preventDefault(); if (usable) ask({ list, act: 'add', id: found ?? word, name: found ? (names.get(found) ?? '') : word, ...(list === 'group' ? { group: group || data.groups[1]! } : {}) }); }}>
                                <Line id='hyta-id' label={t('players.who')} help={t(list === 'admin' || list === 'group' || !running ? 'players.who_id' : 'players.who_name')}><Input id='hyta-id' dir='ltr' maxLength={40} value={typed} onChange={(event) => setTyped(event.target.value)} /></Line>
                                {list === 'group' && <Line id='hyta-group' label={t('players.group')} help={t('players.group_help')}><Select id='hyta-group' value={group || data.groups[1]!} onChange={(next) => setGroup(String(next))} options={data.groups.filter((one) => one !== ADMIN && one !== EVERYBODY).map((one) => ({ value: one, label: groupName(t, one) }))} /></Line>}
                                <div className='hyta-beside'><Button type='submit' isSecondary color='grey' className='hyta-text' disabled={!usable}>{t(`players.add_${list}`)}</Button></div>
                            </form>
                        ) : <Quiet>{t((list === 'admin' || list === 'group') && !manages ? 'players.no_admins' : 'players.no_right')}</Quiet>}
                    </div>
                )}
            </Card>

            <Card title={t('players.known')}>
                <Quiet>{t('players.known_about')}</Quiet>
                <Switch checked={data.keeps} disabled={keep.isPending} onChange={(next) => keep.mutate(next)} label={t('players.keep')} />
                <Quiet className='hyta-after'>{t('players.keep_about')}</Quiet>
                {!!keep.error && <p role='alert' className='hyta-wrong'>{problem(keep.error)}</p>}
                {data.people.length > 8 && <Input type='search' aria-label={t('players.search')} placeholder={t('players.search')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                {known.length === 0 ? <Quiet>{t(wanted ? 'players.no_match' : 'players.known_none')}</Quiet> : (
                    <ul className='hyta-rows'>
                        {known.slice(0, 50).map((one) => (
                            <Row key={one.id} title={<><Name>{one.name}</Name>{tags(one.id)}</>} about={<><bdi dir='ltr'>{one.id}</bdi>{one.last && <><br />{t('players.last', { time: ago(one.last, locale) })}</>}</>}>{buttons(one.id, one.name)}</Row>
                        ))}
                    </ul>
                )}
                {data.people.length > 0 && <Small onClick={() => { clear.reset(); setForget(true); }}>{t('players.forget')}</Small>}
            </Card>

            <Ask open={doing !== null} danger={doing?.act === 'add' && doing.list === 'banned'} title={doing ? t(`players.${doing.act}_${doing.list}`) : ''} go={doing ? t(doing.list === 'gate' ? 'save' : `players.${doing.act}_${doing.list}`) : ''} pending={act.isPending} error={act.error} onClose={() => setDoing(null)} onGo={() => act.mutate()}>
                {doing && doing.list !== 'gate' && <p>{doing.name && <strong><Name>{doing.name}</Name>{' '}</strong>}{doing.id !== doing.name && <bdi dir='ltr'>{doing.id}</bdi>}</p>}
                {doing?.group && <p><Name>{groupName(t, doing.group)}</Name></p>}
                <Quiet>{doing ? t(`players.${doing.act}_${doing.list}_about`) : ''}</Quiet>
                {doing?.list === 'gate' && doing.act === 'add' && ids.allowed.length === 0 && ids.admin.length === 0 && <p className='hyta-wrong'>{t('players.gate_empty')}</p>}
                {doing?.list === 'banned' && doing.act === 'add' && <Line id='hyta-why' label={t('players.why')} help={t('players.why_help')}><Input id='hyta-why' dir='auto' maxLength={200} value={why} onChange={(event) => setWhy(event.target.value)} /></Line>}
            </Ask>
            <Ask open={kick !== null} title={t('players.kick_ask', { name: kick?.name ?? '' })} go={t('players.kick')} pending={out.isPending} error={out.error} onClose={() => setKick(null)} onGo={() => out.mutate()}>
                <p>{t('players.kick_about')}</p>
            </Ask>
            <Ask open={forget} danger title={t('players.forget')} go={t('delete')} pending={clear.isPending} error={clear.error} onClose={() => setForget(false)} onGo={() => clear.mutate()}>
                <p>{t('players.forget_about')}</p>
            </Ask>
        </div>
    );
}
