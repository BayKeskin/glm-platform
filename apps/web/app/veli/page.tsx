import { href } from '@qlm/contracts';
import { Kicker, Rule, StatusLabel, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import { api } from '@/lib/api';

/**
 * V-01 Veli paneli. Çocuklar yalnızca rumuzla görünür (gerçek ad, okul, şehir yok). Sayılar cümle içinde
 * verilir; kırmızı sayı balonu yok. Ayrıntı ve ayarlar V-02'de.
 */
export default async function GuardianPanel() {
  await requireAccount();
  const [t, f, viewer, panel] = await Promise.all([
    getTranslations('guardian.panel'),
    getFormatter(),
    api.me(),
    api.guardianPanel(),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {panel.children.length === 0 ? (
          <p className={s.body}>{t('empty')}</p>
        ) : (
          <>
            <p className={s.lede}>
              {panel.pendingRequests
                ? t('pending', { count: panel.pendingRequests })
                : t('noPending')}{' '}
              <TextLink href={href('V-03')}>{t('approvals')}</TextLink>
            </p>
            <ul className={s.plain}>
              {panel.children.map((c) => (
                <li key={c.linkId} className={s.card}>
                  <span className={s.cardTitle}>
                    {c.penName}{' '}
                    <StatusLabel
                      kind={
                        c.status === 'active'
                          ? 'green'
                          : c.status === 'suspended'
                            ? 'red'
                            : 'yellow'
                      }
                    >
                      {t(`status.${c.status}`)}
                    </StatusLabel>
                  </span>
                  <span className={s.small}>{t('age', { group: c.ageGroup })}</span>
                  <span className={s.small}>
                    {c.lastActiveOn
                      ? t('activity', {
                          date: f.dateTime(new Date(`${c.lastActiveOn}T12:00:00Z`), {
                            day: 'numeric',
                            month: 'long',
                          }),
                          minutes: c.minutesLast7Days,
                          parts: c.partsReadLast7Days,
                        })
                      : t('noActivity')}
                  </span>
                  <span className={s.inline}>
                    <TextLink href={href('V-02', { childId: c.linkId })}>{t('open')}</TextLink>{' '}
                    <TextLink href={`${href('H-14')}?cocuk=${c.linkId}`}>{t('data')}</TextLink>
                  </span>
                </li>
              ))}
            </ul>
          </>
        )}
        <Rule />
        <p className={s.small}>{t('note')}</p>
      </main>
    </>
  );
}
