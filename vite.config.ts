/**
 * Vite build of the ArtifactKit page script → `src/Resources/public/js/artifact-kit.js` (IIFE). The style is copied by
 * `pnpm run build`.
 */
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { defineConfig } from 'vite';

/**
 * Deterministic source hash of the TypeScript/CSS sources and pnpm-lock.yaml (the change detector of buildTimeLabel()).
 *
 * @param dir - Source directory.
 * @returns The first 12 hex characters of the SHA-256.
 */
function sourceBuildId(dir: string): string {
  const root = new URL(`${dir}/`, import.meta.url);
  const hash = createHash('sha256');
  const files = (readdirSync(root, { recursive: true }) as string[])
    .filter((file) => !file.includes('.test.') && statSync(new URL(file, root)).isFile())
    .sort();
  for (const file of files) {
    hash.update(file).update(readFileSync(new URL(file, root)));
  }
  hash.update(readFileSync(new URL('pnpm-lock.yaml', import.meta.url)));

  return hash.digest('hex').slice(0, 12);
}

/**
 * Readable, reproducible build time for the "script loaded" line (REQ-ASSETS-005): the committed build-info.json keeps
 * it while the sources do not change.
 *
 * @param dir - Source directory.
 * @returns "2026-12-21 10:00 UTC".
 */
function buildTimeLabel(dir: string): string {
  const sourceHash = sourceBuildId(dir);
  const file = new URL('build-info.json', import.meta.url);
  let info: { sourceHash?: string; builtAt?: string } = {};
  try {
    info = JSON.parse(readFileSync(file, 'utf8')) as typeof info;
  } catch {
    // Missing or unreadable: written below.
  }
  if (info.sourceHash !== sourceHash || typeof info.builtAt !== 'string') {
    info = { sourceHash, builtAt: `${new Date().toISOString().slice(0, 16)}Z` };
    writeFileSync(file, `${JSON.stringify(info, null, 2)}\n`);
  }

  return (info.builtAt as string).replace('T', ' ').replace('Z', ' UTC');
}

export default defineConfig({
  define: {
    __ARTIFACT_KIT_BUILD_TIME__: JSON.stringify(buildTimeLabel('src/Resources/assets')),
  },
  build: {
    outDir: 'src/Resources/public/js',
    emptyOutDir: false,
    rollupOptions: {
      input: 'src/Resources/assets/src/artifact-kit.ts',
      output: { format: 'iife', entryFileNames: 'artifact-kit.js' },
    },
    minify: true,
    sourcemap: false,
  },
  resolve: { extensions: ['.ts'] },
});
