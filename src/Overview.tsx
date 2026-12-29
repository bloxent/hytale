import { Button, Card, cn, CopyOnClick, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState, type ReactNode } from 'react';
import { useChange, useRead, type Overview as Data } from './api';
import { Change, Warn } from './Changing';
import type { Go } from './Page';
import { Dot, Name, Pending, Quiet, Row, Small } from './ui';
import { ago, exactly, gigabytes, listed, span, useWords } from './words';

/** One part of the world card. It leads to its tab, where the person may open it. */
const Part = ({ title, onGo, children }: { title: string; onGo?: () => void; children: ReactNode }) =>
    onGo ? <button type='button' className='hyta-part-of' onClick={onGo}><span className='hyta-part-title'>{title}</span>{children}</button> : <div className='hyta-part-of'><span className='hyta-part-title'>{title}</span>{children}</div>;

export function Overview({ go, open }: { go: Go; open: string[] }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const stop = useServerPermission('control.stop');
    const says = useServerPermission('control.console');
    const restarts = useServerPermission('ext.hytale.restart');
    const worlds = useServerPermission('ext.hytale.worlds');
    const files = [useServerPermission('file.create'), useServerPermission('file.update'), useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const query = useRead<Data>('overview', 'overview', { every: 15_000 });
    const [ask, setAsk] = useState(false);
    const [copy, setCopy] = useState(true);
    const [warn, setWarn] = useState(0);
    const [text, setText] = useState('');
    const power = useChange((api) => api.power('start'));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { memory, world, players, mods, version } = data;
    const copies = worlds && files && data.reads;
    const to = (part: string) => (open.includes(part) ? () => go(part) : undefined);
    const fine = !data.problems.some((one) => one.level === 'bad');
    return (
        <div className='hyta-stack'>
            <section className={cn('hyta-card', running && 'hyta-card-on')} aria-label={t('overview.card')}>
                <header className='hyta-card-head'>
                    <div className='hyta-grow'>
                        <p className='hyta-state'><Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(`state.${data.state}`)}{running && data.up >= 60 && <span className='hyta-was'>{span(data.up / 60, locale)}</span>}</p>
                        <h2><Name>{data.name || t('overview.no_name')}</Name></h2>
                        {data.address && <CopyOnClick text={data.address}><button type='button' className='hyta-link' dir='ltr'>{data.address}</button></CopyOnClick>}
                    </div>
                    <div className='hyta-doing'>
                        {data.state === 'offline' && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                        {running && restarts && start && stop && <Button isSecondary color='grey' className='hyta-text' onClick={() => setAsk(true)}>{t('overview.restart')}</Button>}
                    </div>
                </header>
                <div className='hyta-parts'>
                    <Part title={t('overview.world')} onGo={to('worlds')}>
                        <strong><Name>{world ? (world.title ?? world.name) : t('overview.unknown')}</Name></strong>
                        {world && <span className='hyta-quiet'>{listed([...(world.mode ? [t(`choice.mode_${world.mode}`)] : []), ...(world.pvp === null ? [] : [t(world.pvp ? 'overview.pvp' : 'overview.no_pvp')])], locale)}</span>}
                        {world?.saved && <span className='hyta-quiet'>{t('overview.saved', { time: ago(world.saved, locale) })}</span>}
                    </Part>
                    <Part title={t('overview.players')} onGo={to('players')}>
                        <strong>{players.count === null ? (players.seen > 0 ? t('overview.at_least', { count: players.seen }) : t('overview.unknown')) : players.most ? t('overview.of', { count: players.count, most: players.most }) : players.count}</strong>
                        <span className='hyta-quiet'>{players.names.length ? <Name>{listed(players.names.slice(0, 8), locale)}</Name> : !running ? t(data.state === 'offline' ? 'overview.off' : `state.${data.state}`) : t(players.count === 0 ? 'overview.nobody' : players.count === null ? 'overview.not_said' : 'overview.no_names')}</span>
                    </Part>
                    <Part title={t('overview.mods')} onGo={to('mods')}>
                        <strong>{mods ? mods.on : t('overview.unknown')}</strong>
                        {mods && <span className='hyta-quiet'>{mods.breaks > 0 ? <><Dot tone='bad' />{t('overview.breaks', { count: mods.breaks, version: version.newest ?? '' })}</> : mods.wrong > 0 ? <><Dot tone='warn' />{t('overview.wrong', { count: mods.wrong })}</> : mods.unread > 0 ? t('mods.unread', { count: mods.unread }) : mods.on === 0 ? t('mods.none_on') : t('overview.mods_fine')}</span>}
                    </Part>
                </div>
                <footer className='hyta-card-foot'>
                    <span>{t('overview.version')} <bdi dir='ltr'>{version.now ?? t('overview.unknown')}</bdi></span>
                    {version.newer && <button type='button' className='hyta-link' onClick={to('version')}><Dot tone={mods?.breaks ? 'bad' : 'warn'} />{t('overview.newer', { version: version.newest! })}</button>}
                    {running && <span>{memory.limit > 0 ? t('overview.memory_of', { now: gigabytes(memory.now, locale), most: gigabytes(memory.limit, locale) }) : gigabytes(memory.now, locale)}</span>}
                </footer>
                {!!power.error && <p role='alert' className='hyta-wrong'>{problem(power.error)}</p>}
            </section>

            <Signin data={data} />

            <Card title={t('overview.now')}>
                <ul className='hyta-rows'>
                    {fine && <Row tone='good' title={t('overview.fine')} />}
                    {data.problems.map((one) => <Row key={`${one.word}${one.about.name ?? ''}`} tone={one.level === 'bad' ? 'bad' : 'off'} title={t(`checks.${one.word}`, one.about)}>{one.to && open.includes(one.to) && <Small onClick={() => go(one.to!)}>{t('overview.look')}</Small>}</Row>)}
                    {data.next && <Row tone='off' title={t('overview.next', { time: exactly(data.next, locale) })} />}
                </ul>
                {!data.reads && <Quiet>{t('overview.no_files')}</Quiet>}
            </Card>

            <Change open={ask} title={t('overview.restart')} go={t('overview.restart')} state={data.state} disabled={warn > 0 && !text.trim()} run={(api, how) => api.send('post', 'restart', { ...how, copy: copy && copies, warn, text: warn ? text.trim() : '' })} onClose={() => setAsk(false)}>
                <p>{t('restart.about')}</p>
                {(players.count ?? 0) > 0 && <p>{t('restart.on_now', { count: players.count! })}</p>}
                {(version.way === 'always' || version.way === 'on') && version.newer && <p className={mods?.breaks ? 'hyta-wrong' : undefined}>{t(mods?.breaks ? 'restart.brings_breaks' : 'restart.brings', { version: version.newest!, count: mods?.breaks ?? 0 })}</p>}
                {says && <Warn minutes={warn} text={text} onMinutes={setWarn} onText={setText} />}
                {copies && <Switch checked={copy} onChange={setCopy} label={t('plan.copy')} />}
            </Change>
        </div>
    );
}

/** A Hytale server signs in with an account of its owner. The page only asks the game for a code: the sign-in itself happens at Hytale. */
function Signin({ data }: { data: Data }) {
    const { t, locale, problem } = useWords();
    const { how, code, may } = data.signin;
    const send = useChange<unknown, 'begin' | 'keep'>((api, act) => api.send('post', 'signin', { act }), (_, act) => toast.success(t(act === 'keep' ? 'signin.asked_keep' : 'signin.asked')));
    if (!how || (how === 'done' && !code)) return null;
    return (
        <Card title={t('signin.title')}>
            <Quiet>{t(how === 'memory' ? 'signin.memory' : 'signin.about')}</Quiet>
            {!may ? <Quiet>{t('signin.no_right')}</Quiet> : code ? (
                <div className='hyta-stack'>
                    <CopyOnClick text={code.word}><button type='button' className='hyta-code' dir='ltr'>{code.word}</button></CopyOnClick>
                    <Quiet>{t('signin.until', { time: exactly(code.until, locale) })}</Quiet>
                    <a className='hyta-link' href='https://oauth.accounts.hytale.com/oauth2/device/verify' target='_blank' rel='noreferrer noopener'>{t('signin.open')}</a>
                </div>
            ) : null}
            {may && <div className='hyta-row'><Button isSecondary color='grey' className='hyta-text' isLoading={send.isPending} onClick={() => send.mutate(how === 'memory' ? 'keep' : 'begin')}>{t(how === 'memory' ? 'signin.keep' : code ? 'signin.again' : 'signin.begin')}</Button></div>}
            {!!send.error && <p role='alert' className='hyta-wrong'>{problem(send.error)}</p>}
        </Card>
    );
}
