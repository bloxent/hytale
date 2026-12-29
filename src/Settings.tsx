import { Button, Card, Input, Select, Switch, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useMemo, useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Row, type Sheet, type Value } from './api';
import { Change } from './Changing';
import type { Go } from './Page';
import { Ask, Dot, Name, Pending, Quiet, Small } from './ui';
import { exactly, useWords, type Say } from './words';

const choice = (t: Say, value: string) => {
    const key = value === '' ? 'choice.unsaid' : `choice.mode_${value}`;
    const word = t(key);
    return word === key ? value : word;
};
/** A number if it is one. Everything else stays as it was typed, so that it can be seen to be wrong. */
const whole = (typed: string): Value => {
    const text = typed.trim().replace(/[\u0660-\u0669]/g, (one) => String(one.charCodeAt(0) - 0x660));
    return typed === '' ? null : /^-?\d{1,15}$/.test(text) ? Number(text) : typed;
};
const wrong = (row: Row, value: Value) =>
    row.kind === 'whole' ? (value === null ? row.usual !== null : typeof value !== 'number' || !Number.isInteger(value) || (row.min !== null && value < row.min) || (row.max !== null && value > row.max)) : row.id === 'name' && String(value ?? '').trim() === '';

function Field({ row, value, disabled, onChange }: { row: Row; value: Value; disabled?: boolean; onChange: (value: Value) => void }) {
    const { t } = useWords();
    const [seen, setSeen] = useState(false);
    const id = `hyta-${row.id}`;
    const off = disabled || !row.open;
    if (row.kind === 'switch') return <Switch checked={value === true} disabled={off} onChange={onChange} label={t(value ? 'on' : 'off')} />;
    if (row.kind === 'choice') return <Select id={id} disabled={off} value={String(value ?? '')} onChange={(next) => onChange(String(next))} options={row.choices.map((one) => ({ value: one, label: choice(t, one) }))} />;
    // No field of the browser's own kind for numbers: it hands on "8 GB" as nothing at all, and nothing means the usual value.
    if (row.kind === 'whole') return <Input id={id} dir='ltr' inputMode='numeric' autoComplete='off' maxLength={20} disabled={off} placeholder={row.usual === null ? t('settings.usual_word') : undefined} aria-invalid={wrong(row, value)} value={value === null ? '' : String(value)} onChange={(event) => onChange(whole(event.target.value))} />;
    if (row.kind === 'secret')
        return (
            <>
                <Input id={id} type={seen ? 'text' : 'password'} dir='ltr' autoComplete='new-password' maxLength={row.max ?? 100} disabled={off} placeholder={t(row.set ? 'settings.is_set' : 'settings.not_set')} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />
                {!!value && <button type='button' className='hyta-link' onClick={() => setSeen(!seen)}>{t(seen ? 'settings.cover' : 'settings.uncover')}</button>}
            </>
        );
    return <Input id={id} dir='auto' maxLength={row.max ?? 100} disabled={off} aria-invalid={wrong(row, value)} value={String(value ?? '')} onChange={(event) => onChange(event.target.value)} />;
}

/** The settings of the server, or those of one world. */
export function Settings({ world, onClose }: { world?: string; onClose?: () => void; go?: Go; open?: string[] }) {
    const { t, locale, dir } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const which = world === undefined ? {} : { world };
    const query = useRead<Sheet>('settings', 'settings', { params: which });
    const [clear, setClear] = useState(false);
    const [values, setValues] = useState<Record<string, Value>>({});
    const [review, setReview] = useState(false);
    const [back, setBack] = useState<{ id: string; at: string; changes: Record<string, Value> } | null>(null);
    const [list, setList] = useState(false);
    const look = useChange<{ changes: Record<string, Value> }, { id: string; at: string }>((api, one) => api.send('post', 'settings/back', { ...which, id: one.id, look: true }), (data, one) => { setList(false); setBack({ ...one, ...data }); });
    const data = query.data;
    const rows = useMemo(() => new Map(data?.rows.map((one) => [one.id, one])), [data]);
    const changed = data?.rows.filter((row) => row.id in values && (row.kind === 'secret' || values[row.id] !== row.value)) ?? [];
    // Asked before the browser goes elsewhere, also to another tab of this page.
    useNavigationBlocker(() => changed.length > 0, { confirm: sure(t('leave_page')) });
    if (!data) return <Pending error={query.error} again={query.refetch} />;

    const count = (number: number) => new Intl.NumberFormat(locale).format(number);
    const now = (row: Row): Value => (row.id in values ? values[row.id]! : row.kind === 'secret' ? '' : row.value);
    const set = (row: Row, value: Value) => setValues((old) => (value === row.value || (row.kind === 'secret' && value === '') ? Object.fromEntries(Object.entries(old).filter(([key]) => key !== row.id)) : { ...old, [row.id]: value }));
    const said = (row: Row, value: Value): string =>
        row.kind === 'secret' ? t(value === null ? 'settings.not_set' : 'settings.hidden') : typeof value === 'boolean' ? t(value ? 'on' : 'off') : row.kind === 'choice' ? choice(t, String(value ?? '')) : value === null || value === '' ? t(row.kind === 'whole' ? 'settings.usual_word' : 'settings.none') : String(value);
    const table = (some: Row[], next: (row: Row) => Value) => (
        <ul className='hyta-list hyta-scroll' dir={dir}>
            {some.map((row) => (
                <li key={row.id}>
                    <span>{t(`set.${row.id}`)}</span>
                    <strong><Name>{said(row, next(row))}</Name></strong>
                    {row.kind !== 'secret' && <span className='hyta-was'>{t('settings.was', { value: said(row, row.value) })}</span>}
                </li>
            ))}
        </ul>
    );
    const bad = changed.some((row) => wrong(row, now(row)));
    const leave = () => (changed.length === 0 || window.confirm(t('leave_page'))) && onClose?.();
    const groups = [...new Set(data.rows.map((row) => row.group))];

    return (
        <div className='hyta-stack'>
            {world !== undefined && <div className='hyta-row'><h3 className='hyta-grow hyta-title'><Name>{world}</Name></h3><Small onClick={leave}>{t('worlds.close')}</Small></div>}
            <Quiet>{t(world === undefined ? 'settings.about' : 'settings.about_world')}</Quiet>
            {!data.there && <Quiet>{t('checks.fresh')}</Quiet>}
            {data.before.length > 0 && writes && <Small onClick={() => { look.reset(); setList(true); }}>{t('settings.back')}</Small>}
            {groups.map((group) => (
                <Card key={group} title={t(`group.${group}`)}>
                    <div className='hyta-fields'>
                        {data.rows.filter((row) => row.group === group).map((row) => (
                            <div key={row.id} className='hyta-field'>
                                <div className='hyta-about'>
                                    <label id={`hyta-${row.id}-label`} htmlFor={`hyta-${row.id}`}>
                                        {changed.includes(row) && <Dot tone='warn' />}
                                        {t(`set.${row.id}`)}
                                    </label>
                                    <Quiet>{t(`help.${row.id}`)}</Quiet>
                                    {row.kind === 'whole' && <p id={`hyta-${row.id}-range`} className={wrong(row, now(row)) ? 'hyta-wrong' : 'hyta-quiet'}>{row.usual === null ? t('settings.range', { min: count(row.min!), max: count(row.max!) }) : t('settings.range_usual', { min: count(row.min!), max: count(row.max!), usual: count(row.usual) })}</p>}
                                    {!row.open && <Quiet>{t('settings.fixed')}</Quiet>}
                                </div>
                                <div className='hyta-control'>
                                    <Field row={row} value={now(row)} disabled={!writes} onChange={(next) => set(row, next)} />
                                    {row.kind === 'secret' && row.set && writes && row.open && !(row.id in values) && <Small onClick={() => setClear(true)}>{t('settings.clear')}</Small>}
                                    {row.kind === 'secret' && values[row.id] === null && <Quiet>{t('settings.cleared')}</Quiet>}
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>
            ))}
            {changed.length > 0 && (
                <div className='hyta-save'>
                    <span>{t('settings.changed', { count: changed.length })}</span>
                    <Button isSecondary color='grey' className='hyta-text' onClick={() => setValues({})}>{t('discard')}</Button>
                    <Button disabled={bad} onClick={() => setReview(true)}>{t('review')}</Button>
                </div>
            )}
            <Change open={review} title={t('settings.ask')} go={t('save')} state={data.state} run={(api, how) => api.send('post', 'settings', { ...how, ...which, mark: data.mark, values: Object.fromEntries(changed.map((row) => [row.id, now(row)])) })} onClose={() => setReview(false)} onDone={() => setValues({})}>
                {table(changed, now)}
                {changed.some((row) => row.id === 'backup') && <Quiet>{t('settings.backup_where')}</Quiet>}
            </Change>
            <Ask open={list} title={t('settings.back')} go={t('job.close')} pending={look.isPending} error={look.error} onClose={() => setList(false)} onGo={() => setList(false)}>
                <Quiet>{t('settings.back_about')}</Quiet>
                <ul className='hyta-list hyta-scroll'>
                    {data.before.slice(0, 30).map((one) => (
                        <li key={one.id}><span>{exactly(one.at, locale)}</span><Small onClick={() => look.mutate(one)}>{t('settings.compare')}</Small></li>
                    ))}
                </ul>
            </Ask>
            <Change open={back !== null} title={t('settings.back')} go={t('settings.back_go')} state={data.state} disabled={!back || Object.keys(back.changes).length === 0} run={(api, how) => api.send('post', 'settings/back', { ...how, ...which, id: back!.id })} onClose={() => setBack(null)} onDone={() => setValues({})}>
                <p>{t('settings.back_to', { time: back ? exactly(back.at, locale) : '' })}</p>
                {back && (Object.keys(back.changes).length === 0 ? <Quiet>{t('settings.already')}</Quiet> : table(Object.keys(back.changes).map((id) => rows.get(id)).filter((row) => row !== undefined), (row) => back.changes[row.id]!))}
            </Change>
            <Ask open={clear} danger title={t('settings.clear')} go={t('settings.clear')} onClose={() => setClear(false)} onGo={() => { setValues((old) => ({ ...old, password: null })); setClear(false); }}>
                <p>{t('settings.clear_about')}</p>
            </Ask>
        </div>
    );
}
