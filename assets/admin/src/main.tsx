import { createRoot } from 'react-dom/client';
import { App } from './App';

const el = document.getElementById('kelune-smtp-admin-app');
if (el) {
  createRoot(el).render(<App />);
}
