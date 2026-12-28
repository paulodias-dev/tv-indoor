import { StrictMode, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { viewportOrientation } from './device';
import './styles.css';

function Player() {
  const [orientation, setOrientation] = useState(() => viewportOrientation(window.innerWidth, window.innerHeight));
  useEffect(() => {
    const onResize = () => setOrientation(viewportOrientation(window.innerWidth, window.innerHeight));
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);
  return (
    <main className="screen" data-orientation={orientation}>
      <section aria-labelledby="heading">
        <p className="brand">TV Indoor</p>
        <h1 id="heading">Player em preparação</h1>
        <p>O pareamento ainda não está disponível.</p>
      </section>
    </main>
  );
}

createRoot(document.getElementById('root')!).render(<StrictMode><Player /></StrictMode>);
