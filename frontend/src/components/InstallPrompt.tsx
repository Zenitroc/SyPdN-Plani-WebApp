import { useEffect, useState } from 'react';
import { canPromptInstall, isIos, isMobile, isStandalone, onInstallChange, promptInstall } from '../lib/install';
import { Icon } from './Icon';
import { Button, IconButton } from './ui';

const DISMISSED_KEY = 'spn_install_dismissed_at';
const SNOOZE_DAYS = 7;
const SHOW_AFTER_MS = 2500;
const HIDE_AFTER_MS = 25_000;

const snoozed = () => Date.now() - Number(localStorage.getItem(DISMISSED_KEY) || 0) < SNOOZE_DAYS * 86_400_000;

/** Aviso breve, solo en celulares, que ofrece instalar PolliWeb en la pantalla principal. */
export function InstallPrompt() {
  const [visible, setVisible] = useState(false);
  const [native, setNative] = useState(canPromptInstall);

  useEffect(() => {
    if (!isMobile() || isStandalone() || snoozed()) return;
    const off = onInstallChange(() => setNative(canPromptInstall()));
    const show = window.setTimeout(() => setVisible(true), SHOW_AFTER_MS);
    return () => { off(); window.clearTimeout(show); };
  }, []);

  // Es un aviso momentáneo: se va solo si no se toca.
  useEffect(() => {
    if (!visible) return;
    const hide = window.setTimeout(() => setVisible(false), HIDE_AFTER_MS);
    return () => window.clearTimeout(hide);
  }, [visible]);

  if (!visible) return null;

  const dismiss = () => { localStorage.setItem(DISMISSED_KEY, String(Date.now())); setVisible(false); };
  const install = async () => { const accepted = await promptInstall(); if (accepted) setVisible(false); else dismiss(); };

  return (
    <div className="install-toast" role="dialog" aria-label="Instalar PolliWeb">
      <img src="/assets/img/app/icon-192.png" alt="" />
      <div className="grow">
        <strong>Instalá PolliWeb en tu celular</strong>
        {native ? <p>Abrila desde la pantalla principal, como una app.</p>
          : isIos() ? <p>Tocá <Icon name="upload" size={13} /> <b>Compartir</b> y después <b>Agregar a inicio</b>.</p>
          : <p>Abrí el menú <b>⋮</b> del navegador y elegí <b>Instalar app</b> o <b>Agregar a pantalla principal</b>.</p>}
      </div>
      {native && <Button size="sm" icon="download" onClick={install}>Instalar</Button>}
      <IconButton icon="x" label="Ahora no" onClick={dismiss} />
    </div>
  );
}
