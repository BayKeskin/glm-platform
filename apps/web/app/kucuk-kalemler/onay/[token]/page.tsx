import { href } from '@qlm/contracts';
import { Kicker, PrimaryButton, StatusLabel, TextLink } from '@qlm/ui';
import type { Metadata } from 'next';
import { getFormatter, getTranslations } from 'next-intl/server';
import { PostLink } from '@/components/admin/PostLink';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { littlePenConsentAction, littlePenConsentWithdrawAction } from '@/lib/actions/phase2';
import { api, orNotFound } from '@/lib/api';

type Props = {
  params: Promise<{ token: string }>;
  searchParams: Promise<Record<string, string | undefined>>;
};

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations('faz2.consent');
  return { title: t('title') };
}

/**
 * Küçük Kalemler veli onayı (B9; ekran listesinde yok, Varsayım). Öğretmenin gönderdiği yazı veli onay
 * vermeden incelemeye girmez. Bağlantı veliye gider; onay, bağlantının gittiği adresin yetişkin hesabıyla verilir
 * (regions.guardian_verification), reddetmek oturumsuz da olur.
 */
export default async function LittlePenConsentScreen({ params, searchParams }: Props) {
  const { token } = await params;
  const sp = await searchParams;
  const [t, f, viewer, d] = await Promise.all([
    getTranslations('faz2.consent'),
    getFormatter(),
    api.me(),
    orNotFound(api.littlePenConsent(token)),
  ]);
  return (
    <>
      <SiteHeader viewer={viewer} />
      <main className={s.page}>
        <Kicker>{t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {sp.hata && (
          <p role="alert" className={s.note}>
            {sp.hata}
          </p>
        )}
        <p className={s.lede}>
          {t('lede', {
            name: d.childPenName,
            age: d.childAge,
            institution: d.institutionName ?? '',
            hasInstitution: d.institutionName ? 'yes' : 'no',
          })}
        </p>
        <h2 className={s.sectionTitle}>{d.title}</h2>
        <p className={s.body}>{d.text}</p>
        {d.status === 'pending' ? (
          <>
            <p className={s.small}>
              {d.dueOn
                ? t('due', {
                    date: f.dateTime(new Date(`${d.dueOn}T12:00:00Z`), {
                      day: 'numeric',
                      month: 'long',
                    }),
                  })
                : ''}{' '}
              {t('meaning')}
            </p>
            {!viewer && (
              <p className={s.small}>
                {t('signIn')} <TextLink href={href('H-10')}>{t('login')}</TextLink>
              </p>
            )}
            <form action={littlePenConsentAction}>
              <input type="hidden" name="token" value={token} />
              <input type="hidden" name="approve" value="yes" />
              <PrimaryButton type="submit">{t('approve')}</PrimaryButton>
            </form>
            <PostLink action={littlePenConsentAction} fields={{ token, approve: 'no' }}>
              {t('reject')}
            </PostLink>
          </>
        ) : (
          <p className={s.body}>
            <StatusLabel kind={d.status === 'approved' ? 'green' : 'secondary'}>
              {t(`status_${d.status}`)}
            </StatusLabel>
          </p>
        )}
        {d.canWithdraw && d.workId && (
          <ConfirmAction
            action={littlePenConsentWithdrawAction}
            label={t('withdraw')}
            consequence={t('withdrawConsequence')}
            confirm={t('withdrawConfirm')}
            cancel={t('cancel')}
          >
            <input type="hidden" name="token" value={token} />
            <input type="hidden" name="workId" value={d.workId} />
          </ConfirmAction>
        )}
      </main>
    </>
  );
}
