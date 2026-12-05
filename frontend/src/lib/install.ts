// Instalación de PolliWeb como app en el celular (PWA).
// El navegador avisa una sola vez, y temprano, que se puede instalar (`beforeinstallprompt`):
// se guarda el evento acá, antes de montar React, para ofrecerlo cuando corresponda.

type InstallEvent = Event & { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> };

let deferred: InstallEvent | null = null;
const listeners = new Set<() => void>();
const notify = () => listeners.forEach(listener => listener());

export function setupInstall(): void {
  window.addEventListener('beforeinstallprompt', event => {
    event.preventDefault(); // se muestra nuestro aviso en lugar de la barra del navegador
    deferred = event as InstallEvent;
    notify();
  });
  window.addEventListener('appinstalled', () => { deferred = null; notify(); });
  if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => { navigator.serviceWorker.register('/sw.js').catch(() => undefined); });
  }
}

export const onInstallChange = (listener: () => void): (() => void) => { listeners.add(listener); return () => listeners.delete(listener); };

export const canPromptInstall = (): boolean => deferred !== null;

/** Abre el diálogo nativo de instalación. Devuelve true si la persona aceptó. */
export async function promptInstall(): Promise<boolean> {
  if (!deferred) return false;
  const event = deferred;
  deferred = null;
  await event.prompt();
  const { outcome } = await event.userChoice;
  notify();
  return outcome === 'accepted';
}

export const isStandalone = (): boolean =>
  matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;

export const isIos = (): boolean => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export const isMobile = (): boolean => matchMedia('(pointer: coarse)').matches && matchMedia('(max-width: 1024px)').matches;
