import { Button, Card, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useState } from 'react';
import { useChange, useRead, type Version as Data } from './api';
import { Change } from './Changing';
import { Fit } from './fit';
import type { Go } from './Page';
import { Dot, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, listed, useWords } from './words';

/** Which version runs, which one there is, and what every mod says to it before it comes. */
export function Version({ go, open }: { go: Go; open: string[] }) {
    const { t, locale, problem } = useWords();
    const files = ['file.create', 'file.update', 'file.delete', 'file.archive'].map((one) => useServerPermission(one)).every(Boolean);
    const restarts = useServerPermission('ext.hytale.restart');
    const query = useRead<Data>('version', 'version');
    const [ask, setAsk] = useState(false);
    const [sure, setSure] = useState(false);
    const hold = useChange<unknown, boolean>((api, on) => api.send('post', 'version/hold', { on }), () => toast.success(t('saved')));
    const data = query.data;
    const unread = data?.unread ?? 0;
    const { refetch, dataUpdatedAt } = query;
    useEffect(() => {
        if (!unread) return;
        const later = setTimeout(() => void refetch(), 1500);
        return () => clearTimeout(later);
    }, [unread, refetch, dataUpdatedAt]);
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const now = data.now.version;
    const breaks = data.mods.filter((one) => one.fits === 'no');
    const comes = data.way === 'always' || data.way === 'on';
    const brings = data.way !== 'none' && (comes || data.turns);
    return (
        <div className='hyta-stack'>
            <Card title={t('version.title')}>
                <dl className='hyta-pairs'>
                    <div><dt>{t('version.now')}</dt><dd>{now ? <bdi dir='ltr'>{now}</bdi> : t('overview.unknown')}{data.now.changed && <Quiet>{t('version.since', { time: exactly(data.now.changed, locale) })}</Quiet>}</dd></div>
                    <div><dt>{t(data.line === 'release' ? 'version.newest' : 'version.newest_pre')}</dt><dd>{data.newest ? <bdi dir='ltr'>{data.newest}</bdi> : t('overview.unknown')}{data.at && <Quiet>{t('version.published', { time: exactly(data.at, locale) })}</Quiet>}</dd></div>
                </dl>
                {!data.asks && <Quiet>{t('version.not_asked')}</Quiet>}
                {data.asks && !data.newest && <Quiet>{t('version.no_answer')}</Quiet>}
                <p>{t(`version.way_${data.way}`)}</p>
                {data.newer && brings && restarts && files && <div className='hyta-row'><Button onClick={() => { setSure(false); setAsk(true); }}>{t('version.update')}</Button></div>}
                {!data.newer && data.newest && now && <p className='hyta-row'><Dot tone='good' /><span>{t('version.up_to_date')}</span></p>}
                {restarts && data.holds && (data.way === 'on' || data.way === 'held') && (
                    <>
                        <Switch checked={data.way === 'held'} disabled={hold.isPending} onChange={(next) => hold.mutate(next)} label={t('version.hold', { version: now! })} />
                        <Quiet className='hyta-after'>{t('version.hold_about')}</Quiet>
                        {!!hold.error && <p role='alert' className='hyta-wrong'>{problem(hold.error)}</p>}
                    </>
                )}
            </Card>

            {data.mods.length > 0 && (
                <Card title={data.for ? t('version.mods', { version: data.for }) : t('mods.title')}>
                    <Quiet>{t('version.mods_about')}</Quiet>
                    {unread > 0 && <Quiet>{t('mods.unread', { count: unread })}</Quiet>}
                    <ul className='hyta-rows'>
                        {[...data.mods].sort((one, other) => Number(other.fits === 'no') - Number(one.fits === 'no')).map((one) => <Row key={one.id} title={<><Name>{one.name}</Name>{one.version && <span className='hyta-tag'><bdi dir='ltr'>{one.version}</bdi></span>}<Fit fits={one.fits} version={data.for} said={one.range} /></>} about={one.range ? t('mods.range', { name: one.range }) : t('version.no_range')} />)}
                    </ul>
                    {open.includes('mods') && <Small onClick={() => go('mods')}>{t('version.to_mods')}</Small>}
                </Card>
            )}

            {data.all.length > 0 && (
                <Card title={t('version.all')}>
                    <Quiet>{t('version.all_about')}</Quiet>
                    <p className='hyta-versions'>{data.all.map((one) => <bdi key={one} dir='ltr' className='hyta-tag'>{one}</bdi>)}</p>
                </Card>
            )}

            <Change open={ask} title={t('version.ask', { version: data.newest ?? '' })} go={t('version.update')} state={data.state} disabled={(breaks.length > 0 && !sure) || unread > 0} run={(api, how) => api.send('post', 'version/update', how)} onClose={() => setAsk(false)}>
                <p>{t('version.ask_about')}</p>
                <p className='hyta-wrong'>{t('version.no_way_back')}</p>
                {breaks.length > 0 && (
                    <>
                        <p className='hyta-wrong'>{t('mods.breaks', { version: data.newest ?? '', name: listed(breaks.map((one) => one.name), locale) })}</p>
                        <Switch checked={sure} onChange={setSure} label={t('version.anyway')} />
                    </>
                )}
                {(data.way === 'off' || data.way === 'held') && <Quiet>{t('version.switches')}</Quiet>}
            </Change>
        </div>
    );
}
