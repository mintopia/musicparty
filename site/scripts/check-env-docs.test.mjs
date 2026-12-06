import assert from 'node:assert/strict';
import { test } from 'node:test';
import { checkEnvDocs, envKeys, undocumentedKeys } from './check-env-docs.mjs';

test('envKeys reads active and commented keys, ignores prose comments', () => {
    const keys = envKeys('# Pin a release, for example 4.0.0.\n# MUSICPARTY_TAG=latest\nAPP_URL=x\nAPP_URL=y\n');
    assert.deepEqual(keys, ['MUSICPARTY_TAG', 'APP_URL']);
});

test('undocumentedKeys requires a backticked key', () => {
    assert.deepEqual(undocumentedKeys(['APP_URL', 'APP_KEY'], 'Set `APP_URL` and APP_KEY'), ['APP_KEY']);
});

test('checkEnvDocs reports the file a missing key came from', () => {
    const files = { 'site/docs/reference/environment.md': '`A`', '.env.example': 'A=1\nB=2\n', 'example/.env.example': 'A=1\n' };
    assert.deepEqual(checkEnvDocs((path) => files[path]), [{ file: '.env.example', key: 'B' }]);
});

test('the real reference documents every .env.example key', () => {
    assert.deepEqual(checkEnvDocs(), []);
});
