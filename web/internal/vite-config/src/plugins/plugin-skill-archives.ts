import type { Plugin } from 'vite';

import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

import archiver from 'archiver';

/** 插件只在已声明的前端资源内交付 Skill；公开导出移除插件后不保留业务包引用。 */
export function pluginSkillArchives(viewRoots: string[]): Plugin {
  return {
    apply: 'build',
    name: 'xadmin-plugin-skill-archives',
    async generateBundle() {
      const manifest: Record<string, { file: string; sha256: string }> = {};
      for (const viewRoot of [...viewRoots].sort()) {
        const skillRoot = path.join(viewRoot, 'skills');
        if (!fs.existsSync(skillRoot)) continue;
        if (fs.lstatSync(skillRoot).isSymbolicLink()) throw new Error('Skill 资源目录不能为软链');

        for (const entry of fs.readdirSync(skillRoot, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
          if (!entry.isDirectory() || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/u.test(entry.name)) {
            throw new Error(`Skill 目录名称或类型无效：${entry.name}`);
          }
          if (manifest[entry.name]) throw new Error(`Skill 名称重复：${entry.name}`);
          const root = path.join(skillRoot, entry.name);
          if (!fs.existsSync(path.join(root, 'SKILL.md'))) throw new Error(`Skill 缺少 SKILL.md：${entry.name}`);
          const files: Array<{ content: Buffer; name: string }> = [];
          let bytes = 0;
          const collect = (directory: string) => {
            for (const file of fs.readdirSync(directory, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
              const absolute = path.join(directory, file.name);
              // Skill 下载包会公开发布，拒绝软链、隐藏文件和非文档资源，避免带出本机文件或业务源码。
              if (file.isSymbolicLink() || file.name.startsWith('.')) throw new Error(`Skill 包含不允许发布的文件：${file.name}`);
              if (file.isDirectory()) {
                collect(absolute);
              } else if (file.isFile() && /\.(?:md|txt|json)$/u.test(file.name)) {
                const content = fs.readFileSync(absolute);
                bytes += content.length;
                if (bytes > 2 * 1024 * 1024 || files.length >= 100) throw new Error('Skill 文档包超过大小或文件数量限制');
                files.push({ content, name: `${entry.name}/${path.relative(root, absolute).split(path.sep).join('/')}` });
              } else {
                throw new Error(`Skill 文档包不支持此文件：${file.name}`);
              }
            }
          };
          collect(root);
          const archive = archiver('zip', { zlib: { level: 9 } });
          const chunks: Buffer[] = [];
          const complete = new Promise<Buffer>((resolve, reject) => {
            archive.on('data', (chunk: Buffer) => chunks.push(chunk));
            archive.on('error', reject);
            archive.on('end', () => resolve(Buffer.concat(chunks)));
          });
          // 固定归档顺序、权限和时间，使同一 Skill 内容产生稳定的下载摘要。
          for (const file of files) archive.append(file.content, { name: file.name, date: new Date('1980-01-01T00:00:00Z'), mode: 0o644 });
          const [, source] = await Promise.all([archive.finalize(), complete]);
          const fileName = `static/skills/${entry.name}.zip`;
          manifest[entry.name] = { file: fileName, sha256: createHash('sha256').update(source).digest('hex') };
          this.emitFile({ type: 'asset', fileName, source });
        }
      }
      this.emitFile({ type: 'asset', fileName: 'static/skills/manifest.json', source: JSON.stringify(manifest) });
    },
  };
}
