import { Button, Card, Input, Select, Spinner, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type World, type Worlds as Data } from './api';
import { Arrivals } from './Arrivals';
import { Change } from './Changing';
import { Settings } from './Settings';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { ago, exactly, listed, size, useWords } from './words';

type From = 'copy' | 'auto' | 'world' | 'file';
type Doing =
    | { what: 'copy' | 'choose' | 'drop' | 'rename'; of: string }
    /** worlds: those a copy names itself; an archive is looked into. whole: everything can come back from it. */
    | { what: 'bring'; from: From; id: string; of: string; at?: string; worlds?: string[]; whole: boolean }
    | { what: 'forget'; kind: 'copy' | 'file'; id: string; of: string }
    | { what: 'fresh' };
const NAME = /^[A-Za-z0-9](?:[A-Za-z0-9 _-]{0,38}[A-Za-z0-9])?$/;
const SEED = /^-?\d{1,18}$/;

export function Worlds() {
    const { t, locale, problem } = useWords();
    const updates = useServerPermission('file.update');
    const creates = useServerPermission('file.create');
    const all = [updates, creates, useServerPermission('file.delete'), useServerPermission('file.archive')].every(Boolean);
    const query = useRead<Data>('worlds', 'worlds');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [name, setName] = useState('');
    const [seed, setSeed] = useState('');
    const [mode, setMode] = useState('');
    const [enter, setEnter] = useState(true);
    const [whole, setWhole] = useState(false);
    const [pick, setPick] = useState('');
    const [set, setSet] = useState<string | null>(null);
    const link = useChange<{ url: string }, { from: 'copy' | 'auto'; id: string }>((api, one) => api.get('worlds/link', one), (data) => { location.href = data.url; });
    const auto = useChange((api) => api.send('post', 'worlds/auto'), () => toast.success(t('worlds.auto_begun')));
    const done = () => setDoing(null);
    const drop = useChange((api) => api.send('post', 'worlds/forget', doing?.what === 'forget' ? { what: doing.kind, id: doing.id } : {}), () => { toast.success(t('worlds.gone')); done(); });
    const looks = doing?.what === 'bring' && (doing.from === 'auto' || doing.from === 'file') ? { from: doing.from, id: doing.id } : null;
    const inside = useRead<{ worlds: string[] }>('inside', 'worlds/inside', { params: looks ?? {}, enabled: looks !== null, stale: 300_000 });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (set !== null) return <Settings world={set} onClose={() => setSet(null)} />;
    const there = (of: string) => data.worlds.some((one) => one.name === of);
    const begin = (next: Doing) => {
        if (next.what === 'bring') { setName(next.from === 'world' ? '' : next.of); setWhole(next.whole && next.of === ''); setPick(next.of || next.worlds?.[0] || ''); }
        if (next.what === 'rename') setName(next.of);
        if (next.what === 'fresh') { setName(''); setSeed(''); setMode(''); setEnter(true); }
        drop.reset();
        setDoing(next);
    };
    const asks = doing && doing.what !== 'forget' ? doing : null;
    const bring = asks?.what === 'bring' ? asks : null;
    const within = bring ? (looks ? (inside.data?.worlds ?? []) : (bring.worlds ?? [])).filter(Boolean) : [];
    const chosen = within.includes(pick) ? pick : (within[0] ?? '');
    const as = bring && !name && chosen ? chosen : name;
    const everything = !!bring && bring.whole && whole;
    const replaces = !!bring && (everything ? data.worlds.length > 0 : there(as));
    const taken = data.worlds.some((one) => one.name.toLowerCase() === name.toLowerCase());
    const ready = !asks || (bring ? (!looks || !!inside.data) && (everything || ((NAME.test(as) || replaces) && !(bring.from === 'world' && taken))) : asks.what === 'rename' ? NAME.test(name) && !taken : asks.what === 'fresh' ? NAME.test(name) && !taken && (seed === '' || SEED.test(seed)) : true);
    const about = (one: World) => listed([...(one.title && one.title !== one.name ? [one.title] : []), ...(one.mode ? [t(`choice.mode_${one.mode}`)] : []), ...(one.size !== null ? [size(one.size, locale)] : []), ...(one.changed ? [t('worlds.saved', { time: ago(one.changed, locale) })] : []), ...(one.seed ? [t('worlds.has_seed', { name: one.seed })] : [])], locale);
    const named = (of: string) => (of === '' ? t('worlds.everything') : of);
    return (
        <div className='hyta-stack'>
            <Card title={t('worlds.title')}>
                <Quiet>{t('worlds.about')}</Quiet>
                {!there(data.used) && <Quiet>{t('worlds.coming', { name: data.used })}</Quiet>}
                {data.worlds.length === 0 ? <Quiet>{t('worlds.none')}</Quiet> : (
                    <ul className='hyta-rows'>
                        {data.worlds.map((one) => (
                            <Row key={one.name} tone={one.used ? 'good' : 'off'} title={<><Name>{one.name}</Name>{one.used && <span className='hyta-tag'>{t('worlds.used')}</span>}</>} about={<>{about(one)}{!one.whole && <><br />{t('worlds.half')}</>}</>}>
                                {one.whole && <Small onClick={() => setSet(one.name)}>{t('tabs.settings')}</Small>}
                                {!one.used && updates && creates && <Small onClick={() => begin({ what: 'choose', of: one.name })}>{t('worlds.choose')}</Small>}
                                {all && <Small onClick={() => begin({ what: 'copy', of: one.name })}>{t('worlds.copy')}</Small>}
                                {all && <Small onClick={() => begin({ what: 'bring', from: 'world', id: one.name, of: one.name, worlds: [one.name], whole: false })}>{t('worlds.double')}</Small>}
                                {updates && creates && <Small onClick={() => begin({ what: 'rename', of: one.name })}>{t('worlds.rename')}</Small>}
                                {all && (!one.used || data.worlds.length === 1) && <Small onClick={() => begin({ what: 'drop', of: one.name })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                <div className='hyta-row'>
                    {updates && creates && <Button isSecondary color='grey' className='hyta-text' onClick={() => begin({ what: 'fresh' })}>{t('worlds.fresh')}</Button>}
                    {all && data.worlds.length > 0 && <Button isSecondary color='grey' className='hyta-text' onClick={() => begin({ what: 'copy', of: '' })}>{t('worlds.copy_all')}</Button>}
                </div>
            </Card>

            <Card title={t('worlds.copies')}>
                <Quiet>{t('worlds.copies_about')}{data.most > 0 && ` ${t('worlds.most', { count: data.most })}`}</Quiet>
                {data.copies.length === 0 ? <Quiet>{t('worlds.copies_none')}</Quiet> : (
                    <ul className='hyta-rows'>
                        {data.copies.map((one) => (
                            <Row key={one.id} title={<><Name>{named(one.of)}</Name><span className='hyta-tag'>{exactly(one.at, locale)}</span></>} about={listed([t(`worlds.why_${one.why}`), size(one.size, locale), ...(one.version ? [t('worlds.of_version', { version: one.version })] : []), ...(one.by ? [one.by] : [])], locale)}>
                                {all && <Small onClick={() => begin({ what: 'bring', from: 'copy', id: one.id, of: one.of, at: one.at, worlds: one.of ? [one.of] : one.worlds, whole: one.of === '' })}>{t('worlds.bring')}</Small>}
                                {one.packed && <Small disabled={link.isPending} onClick={() => link.mutate({ from: 'copy', id: one.id })}>{t('worlds.download')}</Small>}
                                {all && <Small onClick={() => begin({ what: 'forget', kind: 'copy', id: one.id, of: named(one.of) })}>{t('delete')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
                {!!link.error && <p role='alert' className='hyta-wrong'>{problem(link.error)}</p>}
            </Card>

            <Card title={t('worlds.autos')}>
                <Quiet>{t(data.autos.on ? 'worlds.autos_about' : 'worlds.autos_off')}</Quiet>
                {data.autos.on && data.autos.all.length === 0 && <Quiet>{t('worlds.autos_none')}</Quiet>}
                {data.autos.all.length > 0 && (
                    <ul className='hyta-rows hyta-scroll'>
                        {data.autos.all.map((one) => (
                            <Row key={one.id} title={exactly(one.at, locale)} about={listed([size(one.size, locale), ...(one.id.startsWith('archive/') ? [t('worlds.kept_longer')] : [])], locale)}>
                                {all && <Small onClick={() => begin({ what: 'bring', from: 'auto', id: one.id, of: '', at: one.at, whole: true })}>{t('worlds.bring')}</Small>}
                                <Small disabled={link.isPending} onClick={() => link.mutate({ from: 'auto', id: one.id })}>{t('worlds.download')}</Small>
                            </Row>
                        ))}
                    </ul>
                )}
                {data.autos.busy && <Quiet>{t('worlds.autos_busy')}</Quiet>}
                {data.autos.on && data.tells && data.state === 'running' && <Button isSecondary color='grey' className='hyta-text' isLoading={auto.isPending} onClick={() => auto.mutate()}>{t('worlds.auto_now')}</Button>}
                {!!auto.error && <p role='alert' className='hyta-wrong'>{problem(auto.error)}</p>}
            </Card>

            {all && (
                <Card title={t('worlds.arrivals')}>
                    <Quiet>{t('worlds.arrivals_about')}</Quiet>
                    <Arrivals what='worlds' list={data.arrivals} folder={data.folder}>
                        {(one) => (
                            <>
                                <Small onClick={() => begin({ what: 'bring', from: 'file', id: one.name, of: '', whole: true })}>{t('worlds.take')}</Small>
                                <Small onClick={() => begin({ what: 'forget', kind: 'file', id: one.name, of: one.name })}>{t('delete')}</Small>
                            </>
                        )}
                    </Arrivals>
                </Card>
            )}

            <Change
                open={asks !== null}
                title={asks ? t(`worlds.${asks.what}_ask`, { name: 'of' in asks ? (asks.of || (bring?.from === 'file' ? bring.id : named(''))) : '' }) : ''}
                go={asks ? t(asks.what !== 'bring' ? (asks.what === 'drop' ? 'delete' : `worlds.${asks.what}`) : asks.from === 'world' ? 'worlds.double' : asks.from === 'file' ? 'worlds.take' : 'worlds.bring') : ''}
                state={data.state}
                disabled={!ready}
                hopeless={!!looks && !!inside.error}
                run={(api, how) =>
                    asks!.what === 'bring' ? api.send('post', 'worlds/bring', { ...how, from: asks!.from, id: asks!.id, of: everything ? '' : chosen, as: everything ? '' : as, replace: replaces })
                    : asks!.what === 'fresh' ? api.send('post', 'worlds/fresh', { ...how, name, seed: seed || null, mode: mode || null, enter })
                    : asks!.what === 'choose' ? api.send('post', 'worlds/choose', { ...how, name: asks!.of })
                    : api.send('post', `worlds/${asks!.what}`, { ...how, of: asks!.of, as: name })}
                onClose={done}
            >
                {asks && <p>{t(asks.what === 'bring' ? `worlds.from_${asks.from}` : asks.what === 'copy' && asks.of === '' ? 'worlds.copy_all_about' : `worlds.${asks.what}_about`, { time: 'at' in asks && asks.at ? exactly(asks.at, locale) : '' })}</p>}
                {looks && !inside.data && (inside.error ? <p role='alert' className='hyta-wrong'>{problem(inside.error)}</p> : <div className='hyta-waiting'><Spinner /></div>)}
                {bring && bring.whole && (!looks || within.length > 0) && <Picks label={t('worlds.how_much')} value={whole ? 'all' : 'one'} onChange={(next) => setWhole(next === 'all')} options={[{ value: 'all', label: t('worlds.everything') }, { value: 'one', label: t('worlds.one') }]} />}
                {bring && !everything && within.length > 1 && <Line id='hyta-pick' label={t('worlds.which')}><Select id='hyta-pick' value={chosen} onChange={(next) => { setPick(String(next)); setName(String(next)); }} options={within.map((one) => ({ value: one, label: one }))} /></Line>}
                {asks && (asks.what === 'rename' || asks.what === 'fresh' || (bring && !everything)) && (
                    <Line id='hyta-world' label={t('worlds.name')} help={t('worlds.name_about')}><Input id='hyta-world' dir='auto' maxLength={100} placeholder={bring ? chosen : undefined} value={name} onChange={(event) => setName(event.target.value)} /></Line>
                )}
                {bring && !(looks && inside.error) && (replaces && !(bring.from === 'world') ? <p className='hyta-wrong'>{t(everything ? 'worlds.replaces_all' : 'worlds.replaces')}</p> : !everything && as && !taken && <Quiet>{t('worlds.beside')}</Quiet>)}
                {asks && (asks.what === 'rename' || asks.what === 'fresh' || bring?.from === 'world') && taken && name !== ('of' in asks ? asks.of : '') && <p className='hyta-wrong'>{t('stops.there', { name })}</p>}
                {asks?.what === 'fresh' && (
                    <>
                        <Line id='hyta-seed' label={t('worlds.seed')} help={t('worlds.seed_about')}><Input id='hyta-seed' dir='ltr' inputMode='numeric' maxLength={19} aria-invalid={seed !== '' && !SEED.test(seed)} value={seed} onChange={(event) => setSeed(event.target.value.trim())} /></Line>
                        <Line id='hyta-mode' label={t('set.world_mode')}><Select id='hyta-mode' value={mode} onChange={(next) => setMode(String(next))} options={['', 'Adventure', 'Creative'].map((one) => ({ value: one, label: t(one ? `choice.mode_${one}` : 'choice.unsaid') }))} /></Line>
                        <Switch checked={enter} onChange={setEnter} label={t('worlds.enter')} />
                    </>
                )}
                {asks?.what === 'drop' && asks.of === data.used && <p className='hyta-wrong'>{t('worlds.drop_used')}</p>}
            </Change>
            <Ask open={doing?.what === 'forget'} danger title={doing?.what === 'forget' ? t('worlds.forget_ask', { name: doing.of }) : ''} go={t('delete')} pending={drop.isPending} error={drop.error} onClose={done} onGo={() => drop.mutate()}>
                <p>{t('worlds.forget_about')}</p>
            </Ask>
        </div>
    );
}
