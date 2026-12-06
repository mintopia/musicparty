import assert from 'node:assert/strict';
import { test } from 'node:test';
import { checkAdminSettingsDocs, settingNames, undocumentedSettings } from './check-admin-settings-docs.mjs';

test('settingNames reads each registered setting label', () => {
    const seeder = "'a' => (object) [\n    'name' => 'Site Name',\n    'validation' => 'x',\n],\n'b' => (object) [\n    'name' => 'It\\'s here',\n],";
    assert.deepEqual(settingNames(seeder), ['Site Name', "It's here"]);
});

test('undocumentedSettings requires a table row', () => {
    assert.deepEqual(undocumentedSettings(['A', 'B'], '| A | note |\nB mentioned in prose'), ['B']);
});

test('checkAdminSettingsDocs fails when the registry is empty', () => {
    assert.throws(() => checkAdminSettingsDocs(() => ''), /No settings found/);
});

test('the real admin page documents every registered setting', () => {
    assert.deepEqual(checkAdminSettingsDocs(), []);
});
