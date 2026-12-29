import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { answered } from './here';

export type Value = string | number | boolean | null;
export interface Job {
    id: number;
    kind: string;
    status: 'running' | 'done' | 'failed';
    step: string;
    note: string | null;
    at: string;
    about: { name?: string; count?: number };
    with: Record<string, string | number>;
    part: [number, number] | null;
}
export interface Problem {
    word: string;
    level: 'bad' | 'note';
    about: Record<string, string | number>;
    to: string | null;
}
/** How a new version comes: with every start, when it is switched on, not while a version is held, or not by the egg at all. */
export type Way = 'always' | 'on' | 'off' | 'held' | 'none';
export interface Overview {
    state: string;
    reads: boolean;
    memory: { now: number; limit: number };
    up: number;
    job: Job | null;
    next: number | null;
    address: string | null;
    name: string | null;
    world: { name: string; title: string | null; mode: string | null; pvp: boolean | null; saved: number | null } | null;
    players: { count: number | null; seen: number; most: number | null; names: string[] };
    mods: { on: number; off: number; unread: number; wrong: number; breaks: number } | null;
    version: { now: string | null; newest: string | null; newer: boolean; way: Way };
    signin: { how: 'needed' | 'code' | 'memory' | 'done' | null; code: { word: string; until: number } | null; may: boolean };
    problems: Problem[];
}
export interface Row {
    id: string;
    group: string;
    kind: 'switch' | 'choice' | 'whole' | 'text' | 'secret';
    value: Value;
    set: boolean;
    usual: number | null;
    min: number | null;
    max: number | null;
    choices: string[];
    open: boolean;
}
export interface Sheet {
    state: string;
    rows: Row[];
    mark: string;
    there: boolean;
    before: { id: string; at: string }[];
}
export type List = 'allowed' | 'admin' | 'banned' | 'group';
export interface People {
    state: string;
    count: number | null;
    reads: boolean;
    keeps: boolean;
    gate: boolean;
    old: boolean;
    groups: string[];
    on: { id: string; name: string; since: number }[];
    people: { id: string; name: string; last: number | null }[];
    rights: { id: string; groups: string[]; joins: boolean }[];
    banned: { id: string; why: string | null; at: string | null; until: string | null }[];
}
export interface Arrival {
    name: string;
    size: number;
    changed: string;
}
export interface World {
    name: string;
    title: string | null;
    used: boolean;
    size: number | null;
    changed: string;
    seed: string | null;
    mode: string | null;
    pvp: boolean | null;
    store: string | null;
    whole: boolean;
}
export interface Worlds {
    state: string;
    worlds: World[];
    used: string;
    /** "of" is empty for a copy of everything. */
    copies: { id: string; at: string; of: string; why: string; by: string | null; size: number; packed: boolean; version: string | null; worlds: string[] }[];
    autos: { on: boolean; busy: boolean; all: { id: string; at: string; size: number }[] };
    arrivals: Arrival[];
    folder: string;
    most: number;
    tells: boolean;
    version: string | null;
}
export type Fits = 'yes' | 'no' | 'any' | 'unlisted' | 'unknown';
export interface Mod {
    id: string;
    file: string;
    on: boolean;
    kind: 'jar' | 'zip' | 'folder';
    size: number | null;
    read: boolean;
    whole: boolean;
    name: string;
    key: string | null;
    version: string | null;
    by: string | null;
    about: string | null;
    range: string | null;
    fits: Fits;
    next: Fits | null;
    told: boolean | null;
    missing: string[];
}
export interface Mods {
    state: string;
    open: boolean;
    version: string | null;
    next: string | null;
    mods: Mod[];
    unread: number;
    gone: { id: string; name: string; at: string }[];
    arrivals: Arrival[];
    configs: { file: string; size: number; changed: string }[];
    folder: string;
}
export interface Found {
    id: string;
    title: string;
    by: string;
    about: string;
    kind: string;
    downloads: number;
    updated: string | null;
}
export interface Install {
    about: Found & { page: string };
    game: string | null;
    versions: { version: string; channel: string; at: string | null; games: string[] }[];
    items: { id: string; title: string; version: string; channel: string; games: string[]; file: string; has: string | null; act: 'new' | 'update' | 'stays'; main: boolean; fits: Fits; against_here: string[] }[];
}
export interface News {
    news: { id: string; project: string; version: string; fits: boolean }[];
    missed: number;
}
export interface Version {
    state: string;
    now: { version: string | null; changed: string | null };
    newest: string | null;
    newer: boolean;
    at: string | null;
    asks: boolean;
    way: Way;
    line: string;
    next: string | null;
    all: string[];
    turns: boolean;
    holds: boolean;
    for: string | null;
    mods: { id: string; name: string; version: string | null; range: string | null; fits: Fits; now: Fits }[];
    unread: number;
}
export interface CfgRow {
    id: number;
    section: string;
    key: string;
    kind: 'switch' | 'whole' | 'number' | 'text' | 'secret';
    value: string | null;
    set: boolean;
}
export interface Config {
    file: string;
    state: string;
    mark: string;
    cut: boolean;
    rows: CfgRow[];
    before: { id: string; at: string }[];
}
export interface Restart {
    on: boolean;
    times: string[];
    days: number[];
    zone: string;
    copy: boolean;
    wait: number;
    careful: boolean;
    warn: number;
    text: string;
}
export interface Plan {
    state: string;
    restart: Restart | null;
    next: number | null;
    note: string | null;
    done: Job[];
}

/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as { response?: { data?: { about?: Record<string, string | number> } } } | null)?.response?.data?.about ?? {};
export const refuse = (stop: string, about = {}) => ({ response: { data: { stop, about } } });

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/hytale`;
    const client = useQueryClient();
    const key = (name: string) => ['hytale', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all, and what stands at Modtale, is not. */
        renew: () => client.invalidateQueries({ queryKey: ['hytale', uuid], predicate: (query) => !['here', 'store'].includes(String(query.queryKey[2])) }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean; params?: object; stale?: number } = {}) {
    const api = useApi();
    return useQuery({ queryKey: options.params ? [...api.key(name), options.params] : api.key(name), queryFn: () => api.get<T>(path, options.params), staleTime: options.stale ?? 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, what: 'worlds' | 'mods', file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', `${what}/upload`);
    if (to.most && file.size > to.most * 1_048_576) throw refuse('too_large', { most: to.most, folder: to.folder });
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject(refuse('upload'));
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
