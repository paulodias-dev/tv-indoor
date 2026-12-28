import { StrictMode, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { checkConnection, type ConnectionStatus } from './api';
import './styles.css';

const labels: Record<ConnectionStatus | 'checking', string> = {
  checking: 'Verificando conexão…',
  online: 'API disponível',
  offline: 'API indisponível',
  unconfigured: 'API não configurada',
};

function App() {
  const [status, setStatus] = useState<ConnectionStatus | 'checking'>('checking');
  const [attempt, setAttempt] = useState(0);
  useEffect(() => {
    let active = true;
    void checkConnection(import.meta.env.VITE_API_BASE_URL).then((value) => {
      if (active) setStatus(value);
    });
    return () => { active = false; };
  }, [attempt]);
  return (
    <main className="min-h-screen bg-slate-50 text-slate-950 flex flex-col">
      <header className="border-b border-slate-200 bg-white px-5 py-4 sm:px-10">
        <h1 className="text-lg font-semibold tracking-tight">TV Indoor</h1>
      </header>
      <section className="mx-auto flex w-full max-w-lg flex-1 flex-col justify-center px-5 py-12">
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
          <h2 className="text-2xl font-semibold tracking-tight">Painel administrativo</h2>
          <p className="mt-3 text-sm leading-6 text-slate-600">A autenticação e os ambientes da matriz e do cliente ainda estão em implementação.</p>
          <div role="status" aria-live="polite" className="mt-6 rounded-lg bg-slate-100 px-4 py-3 text-sm font-medium">{labels[status]}</div>
          <button type="button" disabled={status === 'checking'} onClick={() => { setStatus('checking'); setAttempt((value) => value + 1); }} className="mt-4 w-full rounded-lg bg-slate-900 px-4 py-3 text-sm font-semibold text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 disabled:opacity-50">
            Verificar conexão
          </button>
        </div>
      </section>
    </main>
  );
}

createRoot(document.getElementById('root')!).render(<StrictMode><App /></StrictMode>);
