import type { ReactNode } from 'react';

export function Field({label,children}: {label:string;children:ReactNode}) {
  return <label className="field"><span>{label}</span>{children}</label>;
}
export function Feedback({error,success}: {error?:string;success?:string}) {
  return <>{error && <p role="alert" className="notice error">{error}</p>}{success && <p role="status" className="notice success">{success}</p>}</>;
}
export function Panel({title,children}: {title:string;children:ReactNode}) {
  return <section className="panel"><h2>{title}</h2>{children}</section>;
}
export const message = (error:unknown) => error instanceof Error ? error.message : 'Não foi possível concluir a operação.';
