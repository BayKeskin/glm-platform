'use client';
import { TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';

/** Hata: ne olduğunu ve ne yapılabileceğini söyleyen iki cümle; olay numarası ikincil renkte. */
export default function ErrorPage({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  const t = useTranslations('error');
  return (
    <main
      style={{
        maxWidth: 'var(--l-reading-column)',
        margin: '0 auto',
        padding: 'var(--s-5) var(--s-3)',
      }}
    >
      <h1
        style={{
          fontFamily: 'var(--font-serif)',
          fontSize: 'var(--t-title-size)',
          lineHeight: 'var(--t-title-line)',
          fontWeight: 600,
        }}
      >
        {t('title')}
      </h1>
      <p>{t('body')}</p>
      <TextLink onClick={reset}>{t('retry')}</TextLink>
      {error.digest && (
        <p style={{ color: 'var(--c-secondary)', fontSize: 13 }}>
          {t('incident', { id: error.digest })}
        </p>
      )}
    </main>
  );
}
