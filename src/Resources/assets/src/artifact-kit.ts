/**
 * ArtifactKit page script (IIFE): loaded in the head **without** `defer` so the message stopper is the first
 * listener of the page; the rest starts when the document is parsed.
 */

import {
  describeElement,
  enhancePublish,
  guardFocus,
  serviceWorkerHint,
  setFrameSource,
  stopFrameMessages,
  wantsDebug,
  watchFields,
} from './artifact-kit-lib';
import { createBundleLogger } from './logger';
import { announceScript } from './script-banner';

declare const __ARTIFACT_KIT_BUILD_TIME__: string;

stopFrameMessages(window);

function start(): void {
  announceScript('artifact-kit', typeof __ARTIFACT_KIT_BUILD_TIME__ !== 'undefined' ? __ARTIFACT_KIT_BUILD_TIME__ : undefined);
  const log = createBundleLogger('artifact-kit');
  log.setDebug(wantsDebug(document, (globalThis as { NOWO_CONSOLE?: unknown }).NOWO_CONSOLE));
  document.querySelectorAll<HTMLElement>('[data-nowo-artifact-kit]').forEach((region) => {
    setFrameSource(region, window.location.pathname);
    watchFields(document, region, guardFocus(region, document, (message, element) => log.warn(message, describeElement(element))));
  });
  serviceWorkerHint(document, typeof navigator !== 'undefined' && 'serviceWorker' in navigator && navigator.serviceWorker.controller !== null);
  document.querySelectorAll<HTMLElement>('[data-nowo-artifact-kit-publish]').forEach((holder) => {
    const form = holder.closest('form');
    if (form !== null) {
      enhancePublish(form, window.fetch.bind(window), (url) => window.location.assign(url));
    }
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start, { once: true });
} else {
  start();
}
