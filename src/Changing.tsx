import { Button, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useApi, useChange, useRead, type Api, type Job } from './api';
import { called } from './here';
import { Ask, Dot, Line, Name, Quiet, Small } from './ui';
import { listed, span, useWords } from './words';

/** A change that needs the game to be off: with the server running, the person agrees to a restart. The game writes its files while it runs, so nothing waits in them. */
export function Change<T>({ open, title, go, danger, disabled, hopeless, state, run, onClose, onDone, children }: {
    open: boolean;
    title: string;
    go: string;
    danger?: boolean;
    disabled?: boolean;
    /** It cannot be done at all: what it would do to the server is not said. */
    hopeless?: boolean;
    state: string;
    run: (api: Api, how: { restart?: boolean }) => Promise<T>;
    onClose: () => void;
    onDone?: () => void;
    children?: ReactNode;
}) {
    const { t } = useWords();
    const stop = useServerPermission('control.stop');
    const start = useServerPermission('control.start');
    const power = stop && start;
    const running = state !== 'offline';
    const send = useChange((api) => run(api, running ? { restart: true } : {}), () => {
        toast.success(t(running ? 'restart.begun' : 'saved'));
        onDone?.();
        onClose();
    });
    const close = () => {
        send.reset();
        onClose();
    };
    return (
        <Ask open={open} title={title} go={go} danger={danger} pending={send.isPending} error={send.error} disabled={disabled || (running && !power)} onClose={close} onGo={() => send.mutate()}>
            {children}
            {running && !hopeless && <p className='hyta-wrong'>{t(power ? 'restart.now' : 'restart.no_right')}</p>}
        </Ask>
    );
}

const MINUTES = [0, 1, 5, 10, 15];

/** People are told before the server goes down. What is said is written by a person, in the language of their players. */
export function Warn({ minutes, text, onMinutes, onText }: { minutes: number; text: string; onMinutes: (minutes: number) => void; onText: (text: string) => void }) {
    const { t, locale } = useWords();
    return (
        <>
            <Line id='hyta-warn' label={t('warn.label')} help={t('warn.help')}>
                <Select id='hyta-warn' value={String(minutes)} onChange={(next) => { onMinutes(Number(next)); if (Number(next) && !text.trim()) onText(t('warn.first')); }} options={MINUTES.map((one) => ({ value: String(one), label: one ? t('warn.before', { time: span(one, locale) }) : t('warn.none') }))} />
            </Line>
            {minutes > 0 && <Line id='hyta-text' label={t('warn.text')} help={t('warn.text_help', { name: '{minutes}' })}><Input id='hyta-text' dir='auto' maxLength={200} value={text} onChange={(event) => onText(event.target.value)} /></Line>}
        </>
    );
}

/** What is being done right now, above every tab, and how the last thing ended. */
export function Now() {
    const { t, locale, stopped, problem } = useWords();
    const api = useApi();
    const [away, setAway] = useState<number | null>(null);
    const restarts = useServerPermission('ext.hytale.restart');
    const off = useChange((all) => all.send('post', 'calloff'), () => toast.success(t('job.called_off')));
    const query = useRead<{ job: Job | null }>('now', 'now', { every: 4000 });
    const job = query.data?.job ?? null;
    const status = job && `${job.id}:${job.status}`;
    const before = useRef(status);
    useEffect(() => {
        // Something ended: what the tabs show is old.
        if (before.current && status !== before.current) void api.renew();
        before.current = status;
    });
    if (!job || job.id === away || (job.status === 'done' && !job.note)) return null;
    const running = job.status === 'running';
    return (
        <div role='status' className='hyta-now'>
            <Dot tone={running ? 'warn' : job.status === 'failed' ? 'bad' : 'good'} />
            <div className='hyta-grow'>
                <div className='hyta-title'>{t(`job.${job.kind}`)}{job.about.name && <span className='hyta-tag'><Name>{job.kind === 'settings' ? listed(called(t, job.about.name), locale) : job.about.name}</Name></span>}</div>
                <Quiet>{running ? `${t(`job.step_${job.step}`)}${job.part && ['act', 'fetch'].includes(job.step) ? ` ${t('job.part', { now: job.part[0], all: job.part[1] })}` : ''}` : job.note || job.status === 'failed' ? stopped(job.note ?? 'trouble', job.with) : ''}</Quiet>
                {!!off.error && <p role='alert' className='hyta-wrong'>{problem(off.error)}</p>}
            </div>
            {running && job.step === 'fetch' && restarts && <Small disabled={off.isPending} onClick={() => off.mutate()}>{t('job.call_off')}</Small>}
            {!running && <Button isSecondary color='grey' className='hyta-text' onClick={() => setAway(job.id)}>{t('job.close')}</Button>}
        </div>
    );
}
