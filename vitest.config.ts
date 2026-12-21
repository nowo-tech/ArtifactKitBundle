import { defineConfig } from 'vitest/config';

/**
 * Vitest configuration of the ArtifactKit page script: jsdom, 100% coverage of the library and the logger.
 */
export default defineConfig({
  test: {
    environment: 'jsdom',
    globals: true,
    include: ['src/Resources/assets/**/*.test.ts'],
    coverage: {
      provider: 'v8',
      reporter: ['text', 'text-summary', 'html'],
      reportsDirectory: './coverage-ts',
      include: ['src/Resources/assets/**/*.ts'],
      exclude: ['src/Resources/assets/**/*.test.ts', '**/node_modules/**', 'src/Resources/assets/src/artifact-kit.ts'],
      thresholds: { lines: 100, functions: 100, branches: 100, statements: 100 },
    },
  },
  resolve: { extensions: ['.ts'] },
});
