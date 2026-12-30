/**
 * ArtifactKit page behaviour (contract 4.2, 4.4, 3.3): the message stopper, the frame address on its own page only,
 * the focus guard, the text-field check, the service-worker hint and the publish conflict choices. Every function
 * takes the document / window it works on, so it can be tested without a browser.
 */

/** The text-like input types: a field where a person types (contract 4.4). */
const TEXT_TYPES = new Set(['text', 'search', 'email', 'url', 'tel', 'password', 'number', 'date', 'datetime-local', 'month', 'week', 'time']);

/**
 * Makes a frame inert or not (the attribute: older engines without the `inert` property still keep it).
 *
 * @param frame - The frame.
 * @param inert - Whether it is inert.
 * @returns void
 */
export function setInert(frame: HTMLElement, inert: boolean): void {
  frame.toggleAttribute('inert', inert);
}

/** Header of the script's own form requests. */
export const FETCH_HEADER = 'X-Nowo-Artifact-Kit';

/**
 * Stops every `message` event that comes from an artifact frame, or from an opaque origin, before any other listener
 * of the page sees it. Must run first (the script is loaded in the head without `defer`).
 *
 * @param win - The window to guard.
 * @returns void
 */
export function stopFrameMessages(win: Window): void {
  win.addEventListener(
    'message',
    (event: MessageEvent) => {
      const frames = win.document.querySelectorAll<HTMLIFrameElement>('iframe.nowo-artifact-kit__frame');
      let fromFrame = event.origin === 'null';
      frames.forEach((frame) => {
        if (frame.contentWindow !== null && event.source === frame.contentWindow) {
          fromFrame = true;
        }
      });
      if (fromFrame) {
        event.stopImmediatePropagation();
      }
    },
    true,
  );
}

/**
 * Whether an element is a field a person types in: a text-like input, a textarea, a select or an editable element.
 *
 * @param element - The element to test.
 * @returns True for a text field.
 */
export function isTextField(element: Element): boolean {
  if (element instanceof HTMLInputElement) {
    // The property, not the attribute: the browser turns a missing or unknown type into `text`.
    return TEXT_TYPES.has(element.type);
  }
  if (element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement) {
    return true;
  }

  return element instanceof HTMLElement && element.isContentEditable === true;
}

/**
 * The page and every open shadow root in it (nested ones too), the frame region excepted. Closed shadow roots and the
 * documents of frames cannot be seen from here.
 *
 * @param doc - The page.
 * @param region - The frame region.
 * @returns The page first, then the shadow roots.
 */
export function openRoots(doc: Document, region: Element): Array<Document | ShadowRoot> {
  const roots: Array<Document | ShadowRoot> = [doc];
  // The list grows while it is walked: a shadow root may hold hosts of its own.
  for (const root of roots) {
    root.querySelectorAll('*').forEach((element) => {
      if (element.shadowRoot !== null && !region.contains(element)) {
        roots.push(element.shadowRoot);
      }
    });
  }

  return roots;
}

/**
 * Runs the check again on every change of the page and of its open shadow roots, also the ones added later.
 *
 * @param doc - The page.
 * @param region - The frame region.
 * @param check - What {@link guardFocus} returned.
 * @returns void
 */
export function watchFields(doc: Document, region: Element, check: () => void): void {
  const seen = new WeakSet<Node>();
  const observer = new MutationObserver(() => {
    observe();
    check();
  });
  const observe = (): void => {
    for (const root of openRoots(doc, region)) {
      if (!seen.has(root)) {
        seen.add(root);
        observer.observe(root, { subtree: true, childList: true, attributes: true, attributeFilter: ['contenteditable', 'type'] });
      }
    }
  };
  observe();
}

/**
 * The first text field of the page outside the frame region, or null (contract 4.4: the viewer has none). Fields in
 * open shadow roots count (a search box that is a web component).
 *
 * @param doc - The page.
 * @param region - The frame region (its own controls are not fields).
 * @returns The field, or null.
 */
export function findTextField(doc: Document, region: Element): Element | null {
  for (const root of openRoots(doc, region)) {
    for (const element of Array.from(root.querySelectorAll('input, textarea, select, [contenteditable]'))) {
      if (!region.contains(element) && isTextField(element)) {
        return element;
      }
    }
  }

  return null;
}

/**
 * Sets the frame address held in `data-nowo-artifact-kit-src` (no `Sec-Fetch-Dest` and `require_fetch_metadata` off),
 * only when this is the page's own path: HTML that a script put into another page shows no frame.
 *
 * @param region - The frame region.
 * @param pathname - `location.pathname` of the window.
 * @returns True when the address was set.
 */
export function setFrameSource(region: HTMLElement, pathname: string): boolean {
  const frame = region.querySelector<HTMLIFrameElement>('iframe[data-nowo-artifact-kit-src]');
  const source = frame?.getAttribute('data-nowo-artifact-kit-src') ?? '';
  if (frame === null || frame === undefined || source === '' || region.dataset.pagePath !== pathname) {
    return false;
  }
  frame.src = source;

  return true;
}

/**
 * Whether the page asks for the kit's diagnostics: `<html data-nowo-console="debug">` or
 * `globalThis.NOWO_CONSOLE = 'debug'` (REQ-ASSETS-005 rule 5: off by default).
 *
 * @param doc - The page.
 * @param requested - `globalThis.NOWO_CONSOLE`, when the page sets it.
 * @returns True when diagnostics are wanted.
 */
export function wantsDebug(doc: Document, requested: unknown): boolean {
  return requested === 'debug' || doc.documentElement.dataset.nowoConsole === 'debug';
}

/**
 * Names an element for a log line by its tag, id and name. Never its value: a person may have typed there.
 *
 * @param element - The element.
 * @returns For example `<input id="search" name="q">`.
 */
export function describeElement(element: Element): string {
  const names = ['id', 'name'].filter((name) => element.hasAttribute(name)).map((name) => ` ${name}="${element.getAttribute(name)}"`);

  return `<${element.localName}${names.join('')}>`;
}

/**
 * The focus guard of one frame region (contract 4.4): the frame is `inert` until the pointer enters its box or the
 * person chooses "Enter the content"; `inert` again when the focus goes to anything outside it (and the frame cannot
 * take it back); always `inert`, with the "own window" notice, while a text field exists outside the region.
 *
 * @param region - The frame region.
 * @param doc - The page.
 * @param warn - Where a found text field is reported (the bundle logger, silent unless the page asks for debug).
 * @returns A function that checks the page again (called on every change of the page).
 */
export function guardFocus(region: HTMLElement, doc: Document, warn: (message: string, element: Element) => void): () => void {
  const frame = region.querySelector<HTMLIFrameElement>('iframe');
  const box = region.querySelector<HTMLElement>('[data-nowo-artifact-kit-box]');
  const enter = region.querySelector<HTMLButtonElement>('[data-nowo-artifact-kit-enter]');
  const notice = region.querySelector<HTMLElement>('[data-nowo-artifact-kit-fields]');
  let locked = false;
  let reported: Element | null = null;
  let lastOutside: HTMLElement | null = null;

  const check = (): void => {
    const field = findTextField(doc, region);
    locked = field !== null;
    if (frame !== null && locked) {
      setInert(frame, true);
    }
    if (notice !== null) {
      notice.hidden = !locked;
    }
    if (enter !== null) {
      enter.disabled = locked;
    }
    if (field !== null && field !== reported) {
      reported = field;
      warn('A text field is on this page, so the artifact frame stays inert. Open the content in its own window.', field);
    }
  };
  const release = (): void => {
    // Look again now: a shadow root attached to an element that was already there changes nothing an observer sees.
    check();
    if (frame !== null && !locked) {
      setInert(frame, false);
    }
  };

  box?.addEventListener('pointerenter', release);
  enter?.addEventListener('click', () => {
    release();
    frame?.focus();
  });
  doc.addEventListener(
    'focusin',
    (event: FocusEvent) => {
      const target = event.target;
      if (frame !== null && target instanceof HTMLElement && target !== frame) {
        setInert(frame, true);
        lastOutside = target;
      }
    },
    true,
  );
  doc.defaultView?.addEventListener('blur', () => {
    // The frame took the focus while it should be inert: take it back.
    if (frame !== null && frame.hasAttribute('inert') && lastOutside !== null && doc.activeElement === frame) {
      lastOutside.focus();
    }
  });
  check();

  return check;
}

/**
 * Shows the service-worker hint when a service worker controls this page (contract 4.2).
 *
 * @param doc - The page.
 * @param controlled - Whether `navigator.serviceWorker.controller` is set.
 * @returns void
 */
export function serviceWorkerHint(doc: Document, controlled: boolean): void {
  if (!controlled) {
    return;
  }
  doc.querySelectorAll<HTMLElement>('[data-nowo-artifact-kit-sw]').forEach((hint) => {
    hint.hidden = false;
  });
}

/** The answer of the publish endpoint to the script. */
export type PublishAnswer = { location?: string; error?: string; currentVersion?: number; open?: string; new?: string; title?: string; message?: string };

/**
 * Sends a publish form by `fetch` and keeps the chosen file on a version conflict (contract 3.3): the person may open
 * the new version, publish over it, or save as a new artifact. Any answer the script does not understand falls back to
 * the normal form submit.
 *
 * @param form - The publish form.
 * @param fetcher - `fetch`.
 * @param go - Navigates to an address.
 * @returns void
 */
export function enhancePublish(form: HTMLFormElement, fetcher: typeof fetch, go: (url: string) => void): void {
  const holder = form.querySelector<HTMLElement>('[data-nowo-artifact-kit-publish]');
  const choices = form.querySelector<HTMLElement>('[data-nowo-artifact-kit-choices]');
  if (holder === null || choices === null) {
    return;
  }
  let native = false;

  const send = async (url: string, data: FormData): Promise<void> => {
    let answer: PublishAnswer | null = null;
    try {
      const response = await fetcher(url, { method: 'POST', body: data, headers: { [FETCH_HEADER]: 'fetch' }, credentials: 'same-origin' });
      answer = (response.headers.get('Content-Type') ?? '').includes('application/json') ? ((await response.json()) as PublishAnswer) : null;
    } catch {
      answer = null;
    }
    if (answer !== null && typeof answer.location === 'string') {
      go(answer.location);

      return;
    }
    if (answer !== null && answer.error === 'version_conflict' && typeof answer.currentVersion === 'number') {
      showChoices(answer);

      return;
    }
    native = true;
    form.submit();
  };

  const showChoices = (answer: PublishAnswer): void => {
    choices.replaceChildren();
    const text = form.ownerDocument.createElement('p');
    text.textContent = holder.dataset.conflictText ?? '';
    const open = form.ownerDocument.createElement('a');
    open.href = answer.open ?? '#';
    open.textContent = holder.dataset.openText ?? '';
    open.setAttribute('data-turbo', 'false');
    const over = form.ownerDocument.createElement('button');
    over.type = 'button';
    over.textContent = holder.dataset.overText ?? '';
    over.addEventListener('click', () => {
      const base = form.querySelector<HTMLInputElement>('input[name$="[base]"]');
      if (base !== null) {
        base.value = String(answer.currentVersion);
      }
      void send(form.action, new FormData(form));
    });
    const asNew = form.ownerDocument.createElement('button');
    asNew.type = 'button';
    asNew.textContent = holder.dataset.newText ?? '';
    asNew.addEventListener('click', () => {
      const data = new FormData(form);
      const base = Array.from(data.keys()).find((key) => key.endsWith('[base]'));
      if (base !== undefined) {
        data.delete(base);
      }
      data.set('artifact_kit_publish[title]', answer.title ?? '');
      void send(answer.new ?? form.action, data);
    });
    choices.append(text, open, over, asNew);
    choices.hidden = false;
  };

  form.addEventListener('submit', (event: SubmitEvent) => {
    if (native) {
      return;
    }
    event.preventDefault();
    void send(form.action, new FormData(form));
  });
}
