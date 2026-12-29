import { Button, Card, Input, Select, Spinner, Switch } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useRead, type Found, type Install as Plan } from './api';
import { Change } from './Changing';
import { Fit } from './fit';
import { Name, Picks, Quiet, Row, Small } from './ui';
import { ago, listed, useWords } from './words';

export type Which = { project: string; title: string };

/** Mods at Modtale. */
export function Store({ version, onTake }: { version: string | null; onTake: (one: Which) => void }) {
    const { t, locale, problem } = useWords();
    const [typed, setTyped] = useState('');
    const [words, setWords] = useState('');
    const [order, setOrder] = useState<'popular' | 'updated' | 'new'>('popular');
    const [kind, setKind] = useState('PLUGIN');
    const [fits, setFits] = useState(false);
    const [page, setPage] = useState(1);
    const [shown, setShown] = useState(false);
    const query = useRead<{ count: number; results: Found[]; more: boolean }>('store', 'store', { params: { words, page, order, kind, fits: fits ? 1 : 0 }, enabled: shown, stale: 600_000 });
    return (
        <Card title={t('store.title')}>
            <Quiet>{t('store.about')}</Quiet>
            <form className='hyta-bar' onSubmit={(event) => { event.preventDefault(); setWords(typed.trim()); setPage(1); setShown(true); }}>
                <Input type='search' aria-label={t('store.search')} placeholder={t('store.search')} maxLength={80} value={typed} onChange={(event) => setTyped(event.target.value)} />
                <Button type='submit' isSecondary color='grey' className='hyta-text'>{t(typed.trim() || shown ? 'store.find' : 'store.look')}</Button>
            </form>
            {shown && (
                <div className='hyta-stack hyta-after'>
                    <Picks label={t('store.kind')} value={kind} onChange={(next) => { setKind(next); setPage(1); }} options={['PLUGIN', 'DATA', 'ART'].map((one) => ({ value: one, label: t(`store.kind_${one}`) }))} />
                    <Picks label={t('store.order')} value={order} onChange={(next) => { setOrder(next); setPage(1); }} options={(['popular', 'updated', 'new'] as const).map((one) => ({ value: one, label: t(`store.${one}`) }))} />
                    {version && <Switch checked={fits} onChange={(next) => { setFits(next); setPage(1); }} label={t('store.fits', { version })} />}
                    {fits && <Quiet>{t('store.fits_about')}</Quiet>}
                </div>
            )}
            {query.isFetching && !query.data && <div className='hyta-waiting'><Spinner /></div>}
            {!!query.error && <p role='alert' className='hyta-wrong'>{problem(query.error)}</p>}
            {query.data && (query.data.results.length === 0 ? <Quiet>{t('store.none')}</Quiet> : (
                <ul className='hyta-rows'>
                    {query.data.results.map((one) => (
                        <Row key={one.id} title={<Name>{one.title}</Name>} about={<><Name>{one.about}</Name><br />{listed([one.by, t('store.downloads', { count: new Intl.NumberFormat(locale, { notation: 'compact' }).format(one.downloads) }), ...(one.updated ? [t('store.changed', { time: ago(one.updated, locale) })] : [])], locale)}</>}>
                            <Small onClick={() => onTake({ project: one.id, title: one.title })}>{t('store.take')}</Small>
                        </Row>
                    ))}
                </ul>
            ))}
            {query.data && (page > 1 || query.data.more) && (
                <div className='hyta-row'>
                    <Small disabled={page === 1} onClick={() => setPage(page - 1)}>{t('store.before')}</Small>
                    <Small disabled={!query.data.more} onClick={() => setPage(page + 1)}>{t('store.next')}</Small>
                </div>
            )}
        </Card>
    );
}

/** What an installation brings, before it is begun. */
export function Take({ which, state, onClose }: { which: Which | null; state: string; onClose: () => void }) {
    const { t, locale, problem } = useWords();
    const [version, setVersion] = useState('');
    const query = useRead<Plan>('store', 'store/plan', { params: { project: which?.project, ...(version ? { version } : {}) }, enabled: which !== null, stale: 60_000 });
    const data = query.data;
    const main = data?.items.find((one) => one.main);
    const brings = data?.items.filter((one) => one.act !== 'stays') ?? [];
    const stays = data?.items.filter((one) => one.act === 'stays') ?? [];
    const against = [...new Set(brings.flatMap((one) => one.against_here))];
    const close = () => { setVersion(''); onClose(); };
    return (
        <Change open={which !== null} title={t('store.take_ask', { name: which?.title ?? '' })} go={t('store.take')} disabled={!data || brings.length === 0} state={brings.some((one) => one.act === 'update') ? state : 'offline'} run={(api, how) => api.send('post', 'mods/install', { ...how, project: which!.project, version: main!.version })} onClose={close}>
            {!data || !main ? (query.error ? <p role='alert' className='hyta-wrong'>{problem(query.error)}</p> : <div className='hyta-waiting'><Spinner /></div>) : (
                <>
                    <p><Name>{data.about.about}</Name></p>
                    <p><a className='hyta-link' href={data.about.page} target='_blank' rel='noreferrer noopener'>{t('store.page')}</a></p>
                    {data.versions.length > 1 && (
                        <div className='hyta-line'>
                            <label htmlFor='hyta-version'>{t('overview.version')}</label>
                            <Select id='hyta-version' value={main.version} onChange={(next) => setVersion(String(next))} options={data.versions.map((one) => ({ value: one.version, label: one.channel === 'RELEASE' ? one.version : `${one.version} (${t(`store.${one.channel.toLowerCase()}`)})` }))} />
                        </div>
                    )}
                    {main.games.length > 0 && <Quiet>{t('store.for', { name: listed(main.games.slice(0, 8), locale) })}</Quiet>}
                    <Quiet>{t('store.brings')}</Quiet>
                    <ul className='hyta-list hyta-scroll'>
                        {brings.map((one) => (
                            <li key={one.id}>
                                <span><bdi>{one.title}</bdi></span>
                                <strong><bdi dir='ltr'>{one.version}</bdi></strong>
                                <Fit fits={one.fits} version={data.game} />
                                <span className='hyta-was'>{one.act === 'update' ? t('store.instead', { name: one.has ?? '?' }) : t('store.fresh')}</span>
                            </li>
                        ))}
                    </ul>
                    {brings.length === 0 && <Quiet>{t('mods.none_newer')}</Quiet>}
                    {stays.length > 0 && <Quiet>{t('store.stays', { name: listed(stays.map((one) => one.title), locale) })}</Quiet>}
                    {against.length > 0 && <p className='hyta-wrong'>{t('store.against', { name: listed(against, locale) })}</p>}
                    {brings.some((one) => one.fits === 'unlisted') && data.game && <p className='hyta-wrong'>{t('store.unlisted', { version: data.game })}</p>}
                    <Quiet>{t('store.trust')}</Quiet>
                </>
            )}
        </Change>
    );
}
