/**
 * ArtifactKit page behaviour (contract 4.2, 4.4, 3.3): the message stopper, the frame address on its own page only,
 * the focus guard, the text-field check, the service-worker hint and the publish conflict choices. Every function
 * takes the document / window it works on, so it can be tested without a browser.
 */

/** The text-like input types: a field where a person types (contract 4.4). */
const TEXT_TYPES = new Set(['', 'text', 'search', 'email', 'url', 'tel', 'password', 'number', 'date', 'datetime-local', 'month', 'week', 'time']);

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
    return TEXT_TYPES.has((element.getAttribute('type') ?? '').toLowerCase());
  }
  if (element instanceof HTMLTextAreaElement || element instanceof HTMLSelectElement) {
    return true;
  }

  return element instanceof HTMLElement && element.isContentEditable === true;
}

/**
 * The first text field of the page outside the frame region, or null (contract 4.4: the viewer has none).
 *
 * @param doc - The page.
 * @param region - The frame region (its own controls are not fields).
 * @returns The field, or null.
 */
export function findTextField(doc: Document, region: Element): Element | null {
  for (const element of Array.from(doc.querySelectorAll('input, textarea, select, [contenteditable]'))) {
    if (!region.contains(element) && isTextField(element)) {
      return element;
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
 * The focus guard of one frame region (contract 4.4): the frame is `inert` until the pointer enters its box or the
 * person chooses "Enter the content"; `inert` again when the focus goes to anything outside it (and the frame cannot
 * take it back); always `inert`, with the "own window" notice, while a text field exists outside the region.
 *
 * @param region - The frame region.
 * @param doc - The page.
 * @param warn - Where a found text field is reported (the console).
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
      warn('ArtifactKit: a text field is on this page, so the artifact frame stays inert. Open the content in its own window.', field);
    }
  };
  const release = (): void => {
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
