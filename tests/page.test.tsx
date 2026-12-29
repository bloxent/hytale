// The page as a person sees it, without a browser: its real answers (page.json) and a stand-in for the panel (sdk.tsx).
import { cleanup, fireEvent, render, screen, waitFor, within, configure } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { Suspense, type ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import Page from '../src/Page';
import all from './page.json';
import { answers, calls, go, may } from './sdk';

const base = '/api/client/servers/server-uuid/extensions/hytale';
const copy = <T,>(what: T): T => JSON.parse(JSON.stringify(what));
const show = (what: ReactNode) =>
    render(
        <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
            <Suspense fallback={<i data-wait />}>{what}</Suspense>
        </QueryClientProvider>
    );
const press = (name: string | RegExp, where: HTMLElement = document.body) => fireEvent.click(within(where).getAllByRole('button', { name })[0]!);
const box = () => screen.getByRole('dialog');
const sent = (method: string, path: string) => calls.filter((one) => one.method === method && one.url === base + path);
/** The page takes its language from the person who is signed in. */
const speak = (language: string) => void ((window as any).PterodactylUser = { language });
/** What was asked for is here: something is written and nothing turns any more. */
const settled = () =>
    waitFor(
        () => {
            expect(document.querySelector('.hyta-part [data-wait]')).toBeNull();
            expect(document.querySelector('.hyta-part')!.textContent!.length).toBeGreaterThan(30);
        },
        { timeout: 8000 }
    );
const tab = async (name: string) => fireEvent.click(await screen.findByRole('tab', { name }));

beforeEach(() => {
    calls.length = 0;
    may.no.clear();
    speak('en');
    for (const key of Object.keys(answers)) delete answers[key];
    for (const [name, said] of Object.entries(copy(all))) answers[`get ${base}/${name}`] = said;
    answers[`get ${base}/store/news`] = { news: [], missed: 0 };
    answers[`get ${base}/store`] = { count: 0, results: [], more: false };
    go({ to: '/server/abc/hytale' });
});
// A busy computer needs longer than a second for the first page.
configure({ asyncUtilTimeout: 8000 });
afterEach(cleanup);

describe('the page', () => {
    it('shows the server as a card', async () => {
        show(<Page />);
        expect((await screen.findAllByText('Oak')).length).toBeGreaterThan(0);
        expect(document.body.textContent).toContain('1 of 20');
        expect(document.body.textContent).toContain('0.8.0');
        expect(document.body.textContent).toContain('Bob');
        expect(document.body.textContent).toContain('1 not made for 0.8.3');
    });
    it('every tab opens, and no word is missing', async () => {
        show(<Page />);
        for (const name of ['Settings', 'Players', 'Worlds', 'Mods', 'Version']) {
            await tab(name);
            await settled();
            expect(document.body.textContent).not.toMatch(/\b(overview|settings|players|worlds|mods|version|plan|set|help|fit|job|checks|stops)\.[a-z_]+\b/);
            expect(document.querySelector('.hyta-part [role=alert]')).toBeNull();
        }
    });
    it('who may less sees less', async () => {
        may.no.add('ext.hytale.worlds').add('ext.hytale.mods').add('ext.hytale.settings');
        show(<Page />);
        await screen.findAllByText('Oak');
        const tabs = screen.getAllByRole('tab').map((one) => one.textContent);
        expect(tabs).not.toContain('Worlds');
        expect(tabs).not.toContain('Mods');
        expect(tabs).not.toContain('Settings');
    });
    it('a change of settings on a running server is asked for once more', async () => {
        show(<Page />);
        await tab('Settings');
        const name = await screen.findByDisplayValue('Oak');
        fireEvent.change(name, { target: { value: 'Birch' } });
        press(/save/i);
        await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeNull());
        expect(sent('post', '/settings')).toEqual([]);
        fireEvent.click(within(box()).getAllByRole('button').at(-1)!);
        await waitFor(() => expect(sent('post', '/settings')).toHaveLength(1));
        expect(sent('post', '/settings')[0]!.data).toMatchObject({ restart: true, values: { name: 'Birch' }, mark: all.settings.mark });
    });
    it.each(['8 GB', '-5', '1e3', '2.5', '0'])('a number that is none is not saved: %s', async (typed) => {
        show(<Page />);
        await tab('Settings');
        for (const id of ['hyta-lives', 'hyta-players']) {
            await waitFor(() => expect(document.getElementById(id)).not.toBeNull());
            const field = document.getElementById(id) as HTMLInputElement;
            fireEvent.change(field, { target: { value: typed } });
            expect(field.value).toBe(typed);
            expect(field.getAttribute('aria-invalid')).toBe('true');
            expect(document.getElementById(`${id}-range`)!.className).toBe('hyta-wrong');
            expect((screen.getByRole('button', { name: /review/i }) as HTMLButtonElement).disabled).toBe(true);
            fireEvent.click(screen.getByRole('button', { name: /discard/i }));
        }
    });
    it('Arabic runs from the right', async () => {
        speak('ar');
        show(<Page />);
        await screen.findAllByText('Oak');
        expect(document.querySelector('.hyta-page')!.getAttribute('dir')).toBe('rtl');
        expect(document.body.textContent).toMatch(/الخادم/);
    });
    it.each(['ar', 'de', 'fr', 'es', 'ru', 'zh'])('every tab in %s', async (language) => {
        speak(language);
        show(<Page />);
        await screen.findAllByText('Oak');
        // Not English under another name.
        expect(screen.getAllByRole('tab').map((one) => one.textContent)).not.toContain('Settings');
        for (let n = 0; n < screen.getAllByRole('tab').length; n++) {
            fireEvent.click(screen.getAllByRole('tab')[n]!);
            await settled();
            expect(document.body.textContent).not.toMatch(/\b(overview|settings|players|worlds|mods|version|plan|set|help|fit|job|checks|stops)\.[a-z_]+\b/);
            expect(document.querySelector('.hyta-part [role=alert]')).toBeNull();
        }
    });
    it('a code to sign in is shown with the way to Hytale only', async () => {
        const one = copy(all.overview) as any;
        one.signin = { how: 'code', code: { word: 'ABCD2345', until: Math.floor(Date.now() / 1000) + 600 }, may: true };
        answers[`get ${base}/overview`] = one;
        show(<Page />);
        expect(await screen.findByText(/ABCD-?2345/)).toBeTruthy();
        const links = [...document.querySelectorAll<HTMLAnchorElement>('a[href^=http]')].map((link) => new URL(link.href).hostname);
        expect(links.filter((host) => !/(^|\.)(hytale\.com|zrzur\.com|github\.com)$/.test(host))).toEqual([]);
        expect(links.some((host) => host.endsWith('hytale.com'))).toBe(true);
    });
    it('a node that is away is said, not shown as empty', async () => {
        answers[`get ${base}/worlds`] = new Error('The node is away');
        show(<Page />);
        await tab('Worlds');
        await waitFor(() => expect(document.querySelector('.hyta-part [role=alert]')).not.toBeNull());
    });
});
