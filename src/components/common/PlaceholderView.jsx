import React from 'react';

export default function PlaceholderView({ title, step, description = 'Bagian ini sedang disiapkan.' }) {
  return (
    <section className="mx-auto flex min-h-[50vh] max-w-3xl flex-col items-center justify-center px-6 py-16 text-center">
      <h1 className="text-2xl font-bold text-foreground">{title}</h1>
      <p className="mt-3 text-muted-foreground">Sedang disiapkan</p>
      <p className="mt-2 max-w-xl text-sm text-muted-foreground">{description}</p>
      <span className="mt-5 rounded-full border border-border px-3 py-1 text-xs font-semibold text-muted-foreground">
        Langkah {step}
      </span>
    </section>
  );
}
