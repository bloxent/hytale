import type { Fits } from './api';
import { Dot } from './ui';
import { useWords } from './words';

const tones = { yes: 'good', no: 'bad', any: 'off', unlisted: 'warn', unknown: 'off' } as const;

/** Whether a mod was made for a version of the game: a dot and a word. `said`: what it says itself, which can be a number of the old kind that nothing can be held against. */
export function Fit({ fits, version, said }: { fits: Fits; version: string | null; said?: string | null }) {
    const { t } = useWords();
    return <span className='hyta-tag'><Dot tone={tones[fits]} />{t(version === null ? 'fit.unknown' : fits === 'unknown' && said ? 'fit.other' : `fit.${fits}`, { version: version ?? '' })}</span>;
}
