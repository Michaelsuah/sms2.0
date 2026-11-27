// RFC 6238 TOTP for the browser tests (Prompt 06): computes the code an authenticator app would show for the key the
// enrolment page displays. SHA-1, 6 digits, 30-second steps, as the server uses.
import { createHmac } from 'node:crypto';

function base32Decode(input: string): Buffer {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const clean = input.replace(/[\s=]/g, '').toUpperCase();
    let bits = '';
    for (const char of clean) {
        const value = alphabet.indexOf(char);
        if (value < 0) throw new Error(`Invalid base32 character: ${char}`);
        bits += value.toString(2).padStart(5, '0');
    }
    const bytes: number[] = [];
    for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
    return Buffer.from(bytes);
}

export function totp(secret: string, at: number = Date.now()): string {
    const counter = Math.floor(at / 1000 / 30);
    const buffer = Buffer.alloc(8);
    buffer.writeBigUInt64BE(BigInt(counter));
    const hmac = createHmac('sha1', base32Decode(secret)).update(buffer).digest();
    const offset = hmac[hmac.length - 1] & 0x0f;
    const code = ((hmac.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).toString();
    return code.padStart(6, '0');
}
