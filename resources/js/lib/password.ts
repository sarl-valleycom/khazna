const LOWER = 'abcdefghijkmnopqrstuvwxyz';
const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const DIGITS = '23456789';
const SYMBOLS = '!@#$%^&*-_=+?';
const ALL = LOWER + UPPER + DIGITS + SYMBOLS;

/** A uniform random index below `max`, from the browser's CSPRNG (no modulo bias). */
function randomIndex(max: number): number {
    const limit = Math.floor(0x100000000 / max) * max;
    const buffer = new Uint32Array(1);

    for (;;) {
        crypto.getRandomValues(buffer);

        if (buffer[0] < limit) {
            return buffer[0] % max;
        }
    }
}

/**
 * A random password for a new secret (VLT-08), made in the browser with
 * crypto.getRandomValues. At least one of each kind of character; letters
 * that look alike (l, I, O, 0, 1) are left out so it can be read aloud.
 */
export function generatePassword(length = 20): string {
    const size = Math.max(length, 8);
    const chars = [LOWER, UPPER, DIGITS, SYMBOLS].map(
        (set) => set[randomIndex(set.length)],
    );

    while (chars.length < size) {
        chars.push(ALL[randomIndex(ALL.length)]);
    }

    // Fisher-Yates, so the guaranteed characters are not always first.
    for (let i = chars.length - 1; i > 0; i--) {
        const j = randomIndex(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }

    return chars.join('');
}
