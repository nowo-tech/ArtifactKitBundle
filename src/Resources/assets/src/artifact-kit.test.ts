/**
 * The entry script: the text-field report goes through the bundle logger, silent unless the page asks for debug
 * (REQ-ASSETS-005 rule 5).
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const PAGE = `<section data-nowo-artifact-kit data-mode="src" data-page-path="/artifacts/s/a/a/1">
  <div data-nowo-artifact-kit-bar><p hidden data-nowo-artifact-kit-fields>f</p></div>
  <div data-nowo-artifact-kit-box><iframe class="nowo-artifact-kit__frame" sandbox="" src="about:blank" inert></iframe></div>
</section><input id="search" name="q" value="typed by a person">`;

async function load(): Promise<void> {
  vi.resetModules();
  await import('./artifact-kit');
}

describe('artifact-kit entry: text-field report', () => {
  beforeEach(() => {
    document.body.innerHTML = PAGE;
    vi.spyOn(console, 'log').mockImplementation(() => undefined);
  });

  afterEach(() => {
    document.body.innerHTML = '';
    delete document.documentElement.dataset.nowoConsole;
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
  });

  it('prints nothing by default, and still locks the frame and shows the notice', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
    await load();
    expect(warn).not.toHaveBeenCalled();
    expect((document.querySelector('iframe') as HTMLIFrameElement).hasAttribute('inert')).toBe(true);
    expect((document.querySelector('[data-nowo-artifact-kit-fields]') as HTMLElement).hidden).toBe(false);
  });

  it.each(['attribute', 'global'])('names the field when the page asks for debug (%s)', async (how) => {
    if (how === 'attribute') {
      document.documentElement.dataset.nowoConsole = 'debug';
    } else {
      vi.stubGlobal('NOWO_CONSOLE', 'debug');
    }
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => undefined);
    await load();
    expect(warn).toHaveBeenCalledTimes(1);
    const line = warn.mock.calls[0].join(' ');
    expect(line).toContain('[artifact-kit]');
    expect(line).toContain('<input id="search" name="q">');
    expect(line).not.toContain('typed by a person');
  });
});
