/**
 * ArtifactKit page script (IIFE): loaded in the head **without** `defer` so the message stopper is the first
 * listener of the page; the rest starts when the document is parsed.
 */

import {
  enhancePublish,
  guardFocus,
  serviceWorkerHint,
  setFrameSource,
  stopFrameMessages,
} from './artifact-kit-lib';
import { announceScript } from './script-banner';

declare const __ARTIFACT_KIT_BUILD_TIME__: string;

stopFrameMessages(window);

function start(): void {
  announceScript('artifact-kit', typeof __ARTIFACT_KIT_BUILD_TIME__ !== 'undefined' ? __ARTIFACT_KIT_BUILD_TIME__ : undefined);
  const checks: Array<() => void> = [];
  document.querySelectorAll<HTMLElement>('[data-nowo-artifact-kit]').forEach((region) => {
    setFrameSource(region, window.location.pathname);
    checks.push(guardFocus(region, document, (message, element) => console.warn(message, element)));
  });
  if (checks.length > 0 && typeof MutationObserver !== 'undefined') {
    new MutationObserver(() => checks.forEach((check) => check())).observe(document.documentElement, { subtree: true, childList: true, attributes: true, attributeFilter: ['contenteditable', 'type'] });
  }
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
