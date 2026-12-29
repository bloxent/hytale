import { Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useState } from 'react';
import { useChange, useRead, type Mod, type Mods as Data, type News } from './api';
import { Arrivals } from './Arrivals';
import { Change } from './Changing';
import { Config } from './Config';
import { Fit } from './fit';
import { Store, Take, type Which } from './Store';
import { Ask, Dot, Name, Pending, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, size, useWords } from './words';

export function Mods() {
    const { t, locale, problem } = useWords();
    const updates = useServerPermission('file.update');
    const creates = useServerPermission('file.create');
    const all = [creates, useServerPermission('file.delete'), useServerPermission('file.archive'), updates].every(Boolean);
    const query = useRead<Data>('mods', 'mods');
    const [turned, setTurned] = useState<string[]>([]);
    const [review, setReview] = useState(false);
    const [drop, setDrop] = useState<Mod | null>(null);
    const [which, setWhich] = useState<Which | null>(null);
    const [file, setFile] = useState<string | null>(null);
    const [replace, setReplace] = useState(false);
    const [last, setLast] = useState<{ act: 'forget' | 'clear'; id?: string; name: string } | null>(null);
    const [config, setConfig] = useState<string | null>(null);
    const [news, setNews] = useState<News | null>(null);
    const [search, setSearch] = useState('');
    const gone = useChange<unknown, { act: string; id?: string; name: string }>((api, what) => api.send('post', 'mods/gone', what), (_, what) => { toast.success(t(what.act === 'back' ? 'mods.is_back' : 'worlds.gone')); setLast(null); });
    const look = useChange<News>((api) => api.get('store/news'), (data) => { setNews(data); toast.success(t(data.news.length ? 'mods.some_newer' : 'mods.none_newer')); });
    const data = query.data;
    // Large archives are read bit by bit: asked again until every mod has said what it is.
    const unread = data?.unread ?? 0;
    const { refetch, dataUpdatedAt } = query;
    useEffect(() => {
        if (!unread) return;
        const later = setTimeout(() => void refetch(), 1500);
        return () => clearTimeout(later);
    }, [unread, refetch, dataUpdatedAt]);
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (config !== null) return <Config file={config} onClose={() => setConfig(null)} />;
    const changed = turned.filter((id) => data.mods.some((one) => one.id === id));
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.mods.filter((one) => !wanted || `${one.name} ${one.key ?? ''} ${one.by ?? ''}`.toLocaleLowerCase().includes(wanted));
    const breaks = data.next ? data.mods.filter((one) => one.on && one.next === 'no' && one.fits !== 'no') : [];
    const fresh = (one: Mod) => news?.news.find((some) => some.id === one.id && some.version !== one.version);
    return (
        <div className='hyta-stack'>
            {!data.open && <Quiet>{t('stops.plan')}</Quiet>}
            <Card title={t('mods.title')}>
                <Quiet>{t('mods.about')}</Quiet>
                {data.next && data.mods.some((one) => one.on) && <p className='hyta-row'><Dot tone={breaks.length ? 'bad' : 'good'} /><span>{breaks.length ? t('mods.breaks', { version: data.next, name: listed(breaks.map((one) => one.name), locale) }) : t('mods.breaks_none', { version: data.next })}</span></p>}
                {unread > 0 && <Quiet>{t('mods.unread', { count: unread })}</Quiet>}
                {data.mods.length > 8 && <Input type='search' aria-label={t('mods.search')} placeholder={t('mods.search')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                {data.mods.length === 0 ? <Quiet>{t('mods.empty')}</Quiet> : shown.length === 0 ? <Quiet>{t('config.no_match')}</Quiet> : (
                    <ul className='hyta-rows'>
                        {shown.map((one) => {
                            const is = one.on !== changed.includes(one.id);
                            const new_ = fresh(one);
                            return (
                                <Row
                                    key={one.id}
                                    title={<><Name>{one.name}</Name>{one.version && <span className='hyta-tag'><bdi dir='ltr'>{one.version}</bdi></span>}{one.read && one.whole && <Fit fits={one.fits} version={data.version} said={one.range} />}{new_ && <span className='hyta-tag'><Dot tone='warn' />{t('mods.newer', { name: new_.version })}</span>}</>}
                                    about={<>
                                        {one.about && <><Name>{one.about}</Name><br /></>}
                                        {listed([...(one.by ? [one.by] : []), ...(one.range && one.range !== '*' ? [t('mods.range', { name: one.range })] : []), ...(one.size !== null ? [size(one.size, locale)] : []), one.file], locale)}
                                        {!one.whole && <><br /><span className='hyta-wrong'>{t('mods.unreadable')}</span></>}
                                        {one.on && one.told === false && <><br />{t('mods.told_off')}</>}
                                        {one.missing.length > 0 && <><br /><span className='hyta-wrong'>{t('mods.missing', { name: listed(one.missing, locale) })}</span></>}
                                    </>}
                                >
                                    <Switch checked={is} disabled={!updates || !creates || (!data.open && !one.on)} onChange={() => setTurned(changed.includes(one.id) ? changed.filter((id) => id !== one.id) : [...changed, one.id])} label={t(is ? 'on' : 'off')} />
                                    {all && data.open && new_ && <Small onClick={() => setWhich({ project: new_.project, title: one.name })}>{t('mods.update')}</Small>}
                                    {all && <Small onClick={() => setDrop(one)}>{t('delete')}</Small>}
                                </Row>
                            );
                        })}
                    </ul>
                )}
                {data.mods.length > 0 && <Button isSecondary color='grey' className='hyta-text' isLoading={look.isPending} onClick={() => look.mutate()}>{t('mods.look')}</Button>}
                {!!look.error && <p role='alert' className='hyta-wrong'>{problem(look.error)}</p>}
                {!!news?.missed && <Quiet>{t('mods.missed', { count: news.missed })}</Quiet>}
            </Card>

            {all && data.open && <Store version={data.version} onTake={setWhich} />}

            {data.configs.length > 0 && (
                <Card title={t('config.title')}>
                    <Quiet>{t('config.title_about')}</Quiet>
                    <ul className='hyta-rows'>
                        {data.configs.map((one) => <Row key={one.file} title={<bdi dir='ltr'>{one.file}</bdi>} about={listed([size(one.size, locale), ago(one.changed, locale)], locale)}><Small onClick={() => setConfig(one.file)}>{t('config.open')}</Small></Row>)}
                    </ul>
                </Card>
            )}

            {all && data.open && (
                <Card title={t('mods.add')}>
                    <Quiet>{t('mods.add_about')}</Quiet>
                    <Arrivals what='mods' list={data.arrivals} folder={data.folder}>
                        {(one) => (
                            <>
                                <Small onClick={() => { setReplace(false); setFile(one.name); }}>{t('mods.take')}</Small>
                                <Small onClick={() => { gone.reset(); setLast({ act: 'clear', name: one.name }); }}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                </Card>
            )}

            {data.gone.length > 0 && (
                <Card title={t('mods.gone')}>
                    <Quiet>{t('mods.gone_about')}</Quiet>
                    <ul className='hyta-rows'>
                        {data.gone.map((one) => (
                            <Row key={`${one.id}/${one.name}`} title={<Name>{one.name}</Name>} about={exactly(one.at, locale)}>
                                {all && <Small disabled={gone.isPending || !data.open} onClick={() => gone.mutate({ act: 'back', id: one.id, name: one.name })}>{t('worlds.bring')}</Small>}
                                {all && <Small onClick={() => { gone.reset(); setLast({ act: 'forget', id: one.id, name: one.name }); }}>{t('mods.forget')}</Small>}
                            </Row>
                        ))}
                    </ul>
                    {!!gone.error && !last && <p role='alert' className='hyta-wrong'>{problem(gone.error)}</p>}
                </Card>
            )}

            {changed.length > 0 && (
                <div className='hyta-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='hyta-text' onClick={() => setTurned([])}>{t('discard')}</Button>
                    <Button onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Take which={which} state={data.state} onClose={() => setWhich(null)} />
            <Change open={review} title={t('mods.ask')} go={t('save')} state={data.state} run={(api, how) => api.send('put', 'mods', { ...how, ids: changed })} onClose={() => setReview(false)} onDone={() => setTurned([])}>
                <ul className='hyta-list hyta-scroll'>{data.mods.filter((one) => changed.includes(one.id)).map((one) => <li key={one.id}><span><Name>{one.name}</Name></span><strong>{t(one.on ? 'off' : 'on')}</strong></li>)}</ul>
                <p>{t('mods.ask_about')}</p>
            </Change>
            {/* A new mod lies beside the others until the next start; only one that takes the place of another needs the game to stop. */}
            <Change open={file !== null} title={t('mods.take_ask')} go={t('mods.take')} state={replace ? data.state : 'offline'} run={(api, how) => api.send('post', 'mods/take', { ...how, file, replace })} onClose={() => setFile(null)}>
                <p><Name>{file}</Name></p>
                <Quiet>{t('mods.take_about')}</Quiet>
                <Switch checked={replace} onChange={setReplace} label={t('mods.replace')} />
            </Change>
            <Change open={drop !== null} title={t('mods.drop_ask')} go={t('delete')} state={drop?.on ? data.state : 'offline'} run={(api, how) => api.send('post', 'mods/drop', { ...how, id: drop!.id })} onClose={() => setDrop(null)}>
                <p><Name>{drop?.name}</Name></p>
                <Quiet>{t('mods.drop_about')}</Quiet>
            </Change>
            <Ask open={last !== null} danger title={t(last?.act === 'clear' ? 'mods.clear_ask' : 'mods.forget_ask')} go={t('delete')} pending={gone.isPending} error={gone.error} onClose={() => setLast(null)} onGo={() => gone.mutate(last!)}>
                <p><Name>{last?.name}</Name></p>
                <Quiet>{t('worlds.forget_about')}</Quiet>
            </Ask>
        </div>
    );
}
