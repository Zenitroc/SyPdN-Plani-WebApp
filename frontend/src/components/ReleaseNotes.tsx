import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { formatReleaseDate, releasePopup, type Release } from '../lib/releases';
import { Icon } from './Icon';
import { Button, Modal } from './ui';

/** Tarjeta destacada de una versión, arriba de las novedades. */
export function ReleaseHighlight({ release }: { release: Release }) {
  return (
    <article className="release-card" aria-labelledby={`release-${release.id}`}>
      <header className="release-hero">
        <span className="release-glow" aria-hidden="true" />
        <div className="release-hero-text">
          <span className="release-eyebrow"><Icon name="sparkles" size={14} /> Nueva versión · {formatReleaseDate(release.date)}</span>
          <h2 id={`release-${release.id}`}>{release.title}</h2>
          <p>{release.summary}</p>
        </div>
        <img className="release-mascot" src="/assets/img/tutorial/PollitoGuia1.png" alt="" />
      </header>
      <ul className="release-items">
        {release.items.map((item, index) => (
          <li key={item.title} className="release-item" style={{ animationDelay: `${120 + index * 60}ms` }}>
            <span className="release-item-icon"><Icon name={item.icon} size={18} /></span>
            <div>
              <h3>{item.title}</h3>
              <p>{item.text}</p>
            </div>
          </li>
        ))}
      </ul>
    </article>
  );
}

/** Aviso breve que aparece al iniciar sesión mientras la versión está vigente. */
export function ReleasePopup() {
  const navigate = useNavigate();
  // Se lee una sola vez al montar: la marca la deja el login y se consume acá.
  const [release, setRelease] = useState<Release | null>(() => releasePopup.take());
  const [silence, setSilence] = useState(false);
  if (!release) return null;

  const close = () => {
    if (silence) releasePopup.dismissForever(release.id);
    setRelease(null);
  };

  return (
    <Modal title={release.title} subtitle={`Novedades del ${formatReleaseDate(release.date)}`} onClose={close}
      footer={<>
        <label className="release-silence"><input type="checkbox" checked={silence} onChange={event => setSilence(event.target.checked)} /> No volver a mostrar</label>
        <Button variant="ghost" onClick={() => { close(); navigate('/app/news'); }}>Ver en Novedades</Button>
        <Button onClick={close}>Entendido</Button>
      </>}>
      <ul className="release-popup-list">
        {release.items.map(item => (
          <li key={item.title}>
            <span className="release-item-icon"><Icon name={item.icon} size={16} /></span>
            <div><strong>{item.title}</strong><p>{item.text}</p></div>
          </li>
        ))}
      </ul>
    </Modal>
  );
}
