// @vitest-environment node
import type { Plugin } from 'vite';

import { createHash } from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

import { afterEach, beforeEach, describe, expect, it } from 'vitest';

import { pluginSkillArchives } from './plugin-skill-archives';

describe('plugin Skill archives', () => {
  let root: string;
  beforeEach(() => { root = fs.mkdtempSync(path.join(os.tmpdir(), 'plugin-skills-')); });
  afterEach(() => { fs.rmSync(root, { recursive: true, force: true }); });

  async function bundle(roots: string[]) {
    const assets: Record<string, Buffer | string> = {};
    const plugin = pluginSkillArchives(roots);
    const hook = plugin.generateBundle as Extract<Plugin['generateBundle'], (...args: any[]) => any>;
    await hook.call({ emitFile: (asset: { fileName: string; source: Buffer | string }) => { assets[asset.fileName] = asset.source; } } as any, {} as any, {}, false);
    return assets;
  }

  function skill(view: string, name: string) {
    const directory = path.join(root, view, 'skills', name);
    fs.mkdirSync(directory, { recursive: true });
    fs.writeFileSync(path.join(directory, 'SKILL.md'), `---\nname: ${name}\ndescription: Analyze example records.\n---\nUse authorized tools.\n`);
    return directory;
  }

  it('publishes reproducible ZIPs and matching hashes only for included plugin roots', async () => {
    skill('included', 'example-analysis');
    skill('excluded', 'private-analysis');
    const assets = await bundle([path.join(root, 'included')]);
    const zip = assets['static/skills/example-analysis.zip'] as Buffer;
    expect(zip.subarray(0, 4).toString('hex')).toBe('504b0304');
    expect(zip.includes(Buffer.from('example-analysis/SKILL.md'))).toBe(true);
    expect(assets['static/skills/private-analysis.zip']).toBeUndefined();
    expect(JSON.parse(String(assets['static/skills/manifest.json']))).toEqual({
      'example-analysis': { file: 'static/skills/example-analysis.zip', sha256: createHash('sha256').update(zip).digest('hex') },
    });
    expect(await bundle([path.join(root, 'included')])).toEqual(assets);
  });

  it('does not retain removed plugin artifacts in a new build', async () => {
    expect(await bundle([])).toEqual({ 'static/skills/manifest.json': '{}' });
  });

  it('rejects symlinks and hidden files instead of packaging external data', async () => {
    const directory = skill('included', 'example-analysis');
    fs.symlinkSync(path.join(directory, 'SKILL.md'), path.join(directory, 'link.md'));
    await expect(bundle([path.join(root, 'included')])).rejects.toThrow('不允许发布');
    fs.unlinkSync(path.join(directory, 'link.md'));
    fs.writeFileSync(path.join(directory, '.env'), 'private');
    await expect(bundle([path.join(root, 'included')])).rejects.toThrow('不允许发布');
  });

  it('fails on colliding Skill names and missing entry documents', async () => {
    skill('one', 'example-analysis');
    const second = skill('two', 'example-analysis');
    await expect(bundle([path.join(root, 'one'), path.join(root, 'two')])).rejects.toThrow('名称重复');
    fs.unlinkSync(path.join(second, 'SKILL.md'));
    await expect(bundle([path.join(root, 'two')])).rejects.toThrow('缺少 SKILL.md');
  });
});
