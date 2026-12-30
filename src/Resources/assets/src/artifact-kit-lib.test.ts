/**
 * Unit tests of the ArtifactKit page behaviour (message stopper, frame address, focus guard, text-field check,
 * service-worker hint, publish conflict choices).
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  describeElement,
  enhancePublish,
  findTextField,
  guardFocus,
  isTextField,
  serviceWorkerHint,
  setFrameSource,
  stopFrameMessages,
  wantsDebug,
  watchFields,
} from './artifact-kit-lib';

function region(mode = 'src', extra = ''): HTMLElement {
  document.body.innerHTML = `<section data-nowo-artifact-kit data-mode="${mode}" data-page-path="/artifacts/s/a/a/1">
    <div data-nowo-artifact-kit-bar><p hidden data-nowo-artifact-kit-fields>f</p><button type="button" data-nowo-artifact-kit-enter>Enter</button></div>
    <div data-nowo-artifact-kit-box><iframe class="nowo-artifact-kit__frame" sandbox="" ${mode === 'data' ? 'data-nowo-artifact-kit-src="https://h/r/t"' : 'src="about:blank"'} inert></iframe></div>
    <p hidden data-nowo-artifact-kit-sw>sw</p>
  </section>${extra}`;

  return document.querySelector<HTMLElement>('[data-nowo-artifact-kit]') as HTMLElement;
}

afterEach(() => {
  document.body.innerHTML = '';
  vi.restoreAllMocks();
});

describe('stopFrameMessages', () => {
  it('stops messages from the frame and from opaque origins, lets the others through', () => {
    region();
    stopFrameMessages(window);
    const seen = vi.fn();
    window.addEventListener('message', seen);
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    window.dispatchEvent(new MessageEvent('message', { data: 1, source: frame.contentWindow }));
    window.dispatchEvent(new MessageEvent('message', { data: 2, origin: 'null' }));
    window.dispatchEvent(new MessageEvent('message', { data: 3, origin: 'https://ok.example' }));
    expect(seen).toHaveBeenCalledTimes(1);
    expect((seen.mock.calls[0][0] as MessageEvent).data).toBe(3);
    window.removeEventListener('message', seen);
  });

  it('ignores a frame without a window', () => {
    document.body.innerHTML = '<iframe class="nowo-artifact-kit__frame"></iframe>';
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    frame.remove();
    document.body.append(frame);
    Object.defineProperty(frame, 'contentWindow', { value: null });
    stopFrameMessages(window);
    const seen = vi.fn();
    window.addEventListener('message', seen);
    window.dispatchEvent(new MessageEvent('message', { data: 1, origin: 'https://x.example' }));
    expect(seen).toHaveBeenCalledTimes(1);
    window.removeEventListener('message', seen);
  });
});

describe('isTextField / findTextField', () => {
  it('classifies fields', () => {
    document.body.innerHTML = '<input id="a"><input id="b" type="checkbox"><input id="c" type="SEARCH"><textarea id="d"></textarea><select id="e"></select><div id="f" contenteditable="true"></div><div id="g"></div>';
    const q = (id: string): Element => document.getElementById(id) as Element;
    Object.defineProperty(q('f'), 'isContentEditable', { value: true });
    expect(isTextField(q('a'))).toBe(true);
    expect(isTextField(q('b'))).toBe(false);
    expect(isTextField(q('c'))).toBe(true);
    expect(isTextField(q('d'))).toBe(true);
    expect(isTextField(q('e'))).toBe(true);
    expect(isTextField(q('f'))).toBe(true);
    expect(isTextField(q('g'))).toBe(false);
    expect(isTextField(document.createElementNS('http://www.w3.org/2000/svg', 'svg'))).toBe(false);
  });

  it('finds only fields outside the region', () => {
    const r = region('src', '<input type="checkbox">');
    r.insertAdjacentHTML('beforeend', '<input id="inside">');
    expect(findTextField(document, r)).toBeNull();
    document.body.insertAdjacentHTML('beforeend', '<textarea id="out"></textarea>');
    expect(findTextField(document, r)?.id).toBe('out');
  });
});

describe('fields the browser shows as text, and shadow roots (audit ZOI-L3)', () => {
  function component(parent: Element, html: string, mode: ShadowRootMode = 'open'): ShadowRoot {
    const host = document.createElement('div');
    parent.append(host);
    const root = host.attachShadow({ mode });
    root.innerHTML = html;

    return root;
  }

  it('an unknown type is a text field', () => {
    document.body.innerHTML = '<input id="a" type="foo"><input id="b" type="range">';
    expect(isTextField(document.getElementById('a') as Element)).toBe(true);
    expect(isTextField(document.getElementById('b') as Element)).toBe(false);
  });

  it('finds a field in open shadow roots, nested ones too, never in the region', () => {
    const r = region();
    component(r, '<input>');
    component(document.body, '<input type="checkbox">');
    expect(findTextField(document, r)).toBeNull();
    const outer = component(document.body, '<section></section>');
    component(outer.querySelector('section') as Element, '<input id="deep">');
    expect(findTextField(document, r)?.id).toBe('deep');
  });

  it('locks the frame when a field appears in a shadow root later', async () => {
    const r = region();
    const root = component(document.body, '<p></p>');
    const warn = vi.fn();
    watchFields(document, r, guardFocus(r, document, warn));
    root.append(document.createElement('textarea'));
    await vi.waitFor(() => expect(warn).toHaveBeenCalledTimes(1));
    root.replaceChildren();
    const enter = r.querySelector('[data-nowo-artifact-kit-enter]') as HTMLButtonElement;
    await vi.waitFor(() => expect(enter.disabled).toBe(false));
    // A component added later is watched too.
    const later = component(document.body, '');
    await new Promise((done) => setTimeout(done, 0));
    later.append(document.createElement('select'));
    await vi.waitFor(() => expect(enter.disabled).toBe(true));
  });

  it('looks again before it releases the frame', () => {
    const host = '<div id="host"></div>';
    const r = region('src', host);
    guardFocus(r, document, vi.fn());
    (document.getElementById('host') as HTMLElement).attachShadow({ mode: 'open' }).innerHTML = '<input>';
    (r.querySelector('[data-nowo-artifact-kit-box]') as HTMLElement).dispatchEvent(new Event('pointerenter'));
    expect((document.querySelector('iframe') as HTMLIFrameElement).hasAttribute('inert')).toBe(true);
  });
});

describe('wantsDebug / describeElement', () => {
  it('is off unless the page asks for debug', () => {
    expect(wantsDebug(document, undefined)).toBe(false);
    expect(wantsDebug(document, 'quiet')).toBe(false);
    expect(wantsDebug(document, 'debug')).toBe(true);
    document.documentElement.dataset.nowoConsole = 'quiet';
    expect(wantsDebug(document, undefined)).toBe(false);
    document.documentElement.dataset.nowoConsole = 'debug';
    expect(wantsDebug(document, undefined)).toBe(true);
    delete document.documentElement.dataset.nowoConsole;
  });

  it('names an element without its value', () => {
    document.body.innerHTML = '<input id="search" name="q" value="typed by a person"><textarea></textarea>';
    expect(describeElement(document.querySelector('input') as Element)).toBe('<input id="search" name="q">');
    expect(describeElement(document.querySelector('textarea') as Element)).toBe('<textarea>');
  });
});

describe('setFrameSource', () => {
  it('sets the address only on the own path', () => {
    const r = region('data');
    expect(setFrameSource(r, '/elsewhere')).toBe(false);
    expect(setFrameSource(r, '/artifacts/s/a/a/1')).toBe(true);
    expect((document.querySelector('iframe') as HTMLIFrameElement).src).toBe('https://h/r/t');
  });

  it('does nothing without a held address', () => {
    expect(setFrameSource(region('src'), '/artifacts/s/a/a/1')).toBe(false);
    const r = region('data');
    (document.querySelector('iframe') as HTMLIFrameElement).setAttribute('data-nowo-artifact-kit-src', '');
    expect(setFrameSource(r, '/artifacts/s/a/a/1')).toBe(false);
  });
});

describe('guardFocus', () => {
  it('releases on pointer enter and on Enter, locks again on focus outside', () => {
    const r = region('src', '<button id="out">x</button>');
    const warn = vi.fn();
    guardFocus(r, document, warn);
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    expect(frame.hasAttribute('inert')).toBe(true);
    (r.querySelector('[data-nowo-artifact-kit-box]') as HTMLElement).dispatchEvent(new Event('pointerenter'));
    expect(frame.hasAttribute('inert')).toBe(false);
    (document.getElementById('out') as HTMLElement).focus();
    expect(frame.hasAttribute('inert')).toBe(true);
    (r.querySelector('[data-nowo-artifact-kit-enter]') as HTMLButtonElement).click();
    expect(frame.hasAttribute('inert')).toBe(false);
    expect(warn).not.toHaveBeenCalled();
  });

  it('keeps the frame inert while a text field exists, and reports it once', () => {
    const r = region('src', '<input id="search">');
    const warn = vi.fn();
    const check = guardFocus(r, document, warn);
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    (r.querySelector('[data-nowo-artifact-kit-box]') as HTMLElement).dispatchEvent(new Event('pointerenter'));
    expect(frame.hasAttribute('inert')).toBe(true);
    expect((r.querySelector('[data-nowo-artifact-kit-fields]') as HTMLElement).hidden).toBe(false);
    expect((r.querySelector('[data-nowo-artifact-kit-enter]') as HTMLButtonElement).disabled).toBe(true);
    check();
    expect(warn).toHaveBeenCalledTimes(1);
    (document.getElementById('search') as HTMLElement).remove();
    check();
    expect((r.querySelector('[data-nowo-artifact-kit-fields]') as HTMLElement).hidden).toBe(true);
  });

  it('takes the focus back when the inert frame took it', () => {
    const r = region('src', '<button id="out">x</button>');
    guardFocus(r, document, vi.fn());
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    const out = document.getElementById('out') as HTMLButtonElement;
    out.focus();
    const back = vi.spyOn(out, 'focus');
    vi.spyOn(document, 'activeElement', 'get').mockReturnValue(frame);
    window.dispatchEvent(new Event('blur'));
    expect(back).toHaveBeenCalled();
  });

  it('does not take the focus back when nothing outside had it or the frame is not focused', () => {
    const r = region('src');
    guardFocus(r, document, vi.fn());
    window.dispatchEvent(new Event('blur'));
    const frame = document.querySelector('iframe') as HTMLIFrameElement;
    frame.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
    expect(frame.hasAttribute('inert')).toBe(true);
  });

  it('works on a region without frame, box, button or notice', () => {
    document.body.innerHTML = '<section data-nowo-artifact-kit></section><input id="x"><button id="y"></button>';
    const r = document.querySelector('section') as HTMLElement;
    const check = guardFocus(r, document, vi.fn());
    (document.getElementById('y') as HTMLElement).focus();
    check();
    expect(r.children.length).toBe(0);
  });
});

describe('serviceWorkerHint', () => {
  it('shows the hint only when controlled', () => {
    region();
    serviceWorkerHint(document, false);
    expect((document.querySelector('[data-nowo-artifact-kit-sw]') as HTMLElement).hidden).toBe(true);
    serviceWorkerHint(document, true);
    expect((document.querySelector('[data-nowo-artifact-kit-sw]') as HTMLElement).hidden).toBe(false);
  });
});

describe('enhancePublish', () => {
  let form: HTMLFormElement;

  beforeEach(() => {
    document.body.innerHTML = `<form action="/p" method="post"><div data-nowo-artifact-kit-publish data-conflict-text="C" data-open-text="O" data-over-text="V" data-new-text="N">
      <input name="artifact_kit_publish[base]" value="3"><input name="artifact_kit_publish[_token]" value="t">
      <div hidden data-nowo-artifact-kit-choices></div></div></form>`;
    form = document.querySelector('form') as HTMLFormElement;
  });

  const json = (body: unknown, status = 200): Response => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
  const flush = async (): Promise<void> => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await new Promise((resolve) => setTimeout(resolve, 0));
  };

  it('goes to the location of a success', async () => {
    const fetcher = vi.fn().mockResolvedValue(json({ location: '/done' }));
    const go = vi.fn();
    enhancePublish(form, fetcher, go);
    form.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    await flush();
    expect(fetcher).toHaveBeenCalledWith('http://localhost:3000/p', expect.objectContaining({ method: 'POST', headers: { 'X-Nowo-Artifact-Kit': 'fetch' } }));
    expect(go).toHaveBeenCalledWith('/done');
  });

  it('offers the three choices on a version conflict', async () => {
    const fetcher = vi.fn().mockResolvedValueOnce(json({ error: 'version_conflict', currentVersion: 5, open: '/v5', new: '/new', title: 'T' }, 409)).mockImplementation(() => Promise.resolve(json({ location: '/ok' })));
    const go = vi.fn();
    enhancePublish(form, fetcher, go);
    form.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    await flush();
    const choices = form.querySelector('[data-nowo-artifact-kit-choices]') as HTMLElement;
    expect(choices.hidden).toBe(false);
    expect((choices.querySelector('a') as HTMLAnchorElement).getAttribute('href')).toBe('/v5');
    const [over, asNew] = Array.from(choices.querySelectorAll('button'));
    over.click();
    await flush();
    expect((form.querySelector('input[name$="[base]"]') as HTMLInputElement).value).toBe('5');
    asNew.click();
    await flush();
    const sent = fetcher.mock.calls[2][1].body as FormData;
    expect(fetcher.mock.calls[2][0]).toBe('/new');
    expect(sent.get('artifact_kit_publish[title]')).toBe('T');
    expect(sent.has('artifact_kit_publish[base]')).toBe(false);
    expect(go).toHaveBeenCalledTimes(2);
  });

  it('uses defaults when the conflict answer or the texts are incomplete', async () => {
    const holder = form.querySelector('[data-nowo-artifact-kit-publish]') as HTMLElement;
    for (const name of ['conflictText', 'openText', 'overText', 'newText']) {
      delete holder.dataset[name];
    }
    (form.querySelector('input[name$="[base]"]') as HTMLInputElement).remove();
    const fetcher = vi.fn().mockResolvedValueOnce(json({ error: 'version_conflict', currentVersion: 2 }, 409)).mockImplementation(() => Promise.resolve(json({ location: '/ok' })));
    enhancePublish(form, fetcher, vi.fn());
    form.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    await flush();
    const choices = form.querySelector('[data-nowo-artifact-kit-choices]') as HTMLElement;
    expect((choices.querySelector('a') as HTMLAnchorElement).getAttribute('href')).toBe('#');
    const [over, asNew] = Array.from(choices.querySelectorAll('button'));
    over.click();
    asNew.click();
    await flush();
    expect(fetcher.mock.calls[2][0]).toBe('http://localhost:3000/p');
    expect((fetcher.mock.calls[2][1].body as FormData).get('artifact_kit_publish[title]')).toBe('');
  });

  it('falls back to the normal submit on HTML, other errors and network failures', async () => {
    const submit = vi.spyOn(form, 'submit').mockImplementation(() => undefined);
    for (const answer of [() => Promise.resolve(new Response('<p>', { status: 422, headers: { 'Content-Type': 'text/html' } })), () => Promise.resolve(new Response('x', { status: 500 })), () => Promise.resolve(json({ error: 'too_large' }, 413)), () => Promise.reject(new Error('net')), () => Promise.resolve({ headers: new Headers(), json: () => Promise.resolve({}) } as unknown as Response)]) {
      const fresh = form.cloneNode(true) as HTMLFormElement;
      form.replaceWith(fresh);
      form = fresh;
      const spy = vi.spyOn(form, 'submit').mockImplementation(() => undefined);
      enhancePublish(form, vi.fn().mockImplementation(answer), vi.fn());
      form.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
      await flush();
      expect(spy).toHaveBeenCalledTimes(1);
      // Once native, the script lets the next submit go.
      const event = new SubmitEvent('submit', { cancelable: true });
      form.dispatchEvent(event);
      expect(event.defaultPrevented).toBe(false);
    }
    expect(submit).not.toHaveBeenCalled();
  });

  it('does nothing on a form without the publish markers', () => {
    document.body.innerHTML = '<form><div data-nowo-artifact-kit-publish></div></form>';
    const plain = document.querySelector('form') as HTMLFormElement;
    enhancePublish(plain, vi.fn(), vi.fn());
    const event = new SubmitEvent('submit', { cancelable: true });
    plain.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
  });
});
