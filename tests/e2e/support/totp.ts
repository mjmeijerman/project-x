/**
 * TOTP on the test side, so the browser can prove the factor the way a person does.
 *
 * A copy of the server's rule (thirty-second steps, six digits, SHA-1, base32 key) and
 * deliberately small: the server's implementation is proved against the RFC vectors in a
 * unit test, and this one only has to agree with it. A shared library would hide the one
 * thing worth reading here - which step the code belongs to.
 */

import { createHash, createHmac } from 'node:crypto';

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const STEP_SECONDS = 30;

function base32Encode(bytes: Buffer): string {
  let bits = '';

  for (const byte of bytes) {
    bits += byte.toString(2).padStart(8, '0');
  }

  let encoded = '';

  for (let index = 0; index < bits.length; index += 5) {
    const group = bits.slice(index, index + 5).padEnd(5, '0');
    encoded += ALPHABET[Number.parseInt(group, 2)];
  }

  return encoded;
}

function base32Decode(input: string): Buffer {
  let bits = '';

  for (const character of input.toUpperCase().replace(/[^A-Z2-7]/g, '')) {
    bits += ALPHABET.indexOf(character).toString(2).padStart(5, '0');
  }

  const bytes: number[] = [];

  for (let index = 0; index + 8 <= bits.length; index += 8) {
    bytes.push(Number.parseInt(bits.slice(index, index + 8), 2));
  }

  return Buffer.from(bytes);
}

/** The key the seeders give a demo account, derived from the address exactly as DemoTwoFactor does. */
export function demoKeyFor(email: string): string {
  const seed = createHash('sha256').update(`vakproef-demo:${email.toLowerCase()}`).digest();

  return base32Encode(seed.subarray(0, 20));
}

export function totp(key: string, at: number = Date.now()): string {
  const step = Math.floor(at / 1000 / STEP_SECONDS);
  const counter = Buffer.alloc(8);

  counter.writeUInt32BE(Math.floor(step / 2 ** 32), 0);
  counter.writeUInt32BE(step % 2 ** 32, 4);

  const digest = createHmac('sha1', base32Decode(key)).update(counter).digest();
  const offset = digest[19] & 0x0f;
  const value =
    ((digest[offset] & 0x7f) << 24) |
    ((digest[offset + 1] & 0xff) << 16) |
    ((digest[offset + 2] & 0xff) << 8) |
    (digest[offset + 3] & 0xff);

  return String(value % 1_000_000).padStart(6, '0');
}
