import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import App from './App';
import { setupInstall } from './lib/install';
import './styles/tokens.css';
import './styles/base.css';
import './styles/components.css';
import './styles/layout.css';
import './styles/pages.css';

setupInstall();

createRoot(document.getElementById('root')!).render(<StrictMode><App /></StrictMode>);
