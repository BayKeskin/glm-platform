import { href } from '@qlm/contracts';
import { Kicker, Rule, StatusLabel, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Check, Field, Group } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { ConfirmAction } from '@/components/reader/ConfirmAction';
import s from '@/components/reader/reader.module.css';
import { SiteHeader } from '@/components/SiteHeader';
import { requireAccount } from '@/lib/account';
import {
  dataRequestAction,
  revokeConsentAction,
  withdrawRequestAction,
} from '@/lib/actions/guardian';
import { api } from '@/lib/api';

type Props = { searchParams: Promise<Record<string, string | undefined>> };
const RESULT_KIND = {
  open: 'yellow',
  in_progress: 'yellow',
  completed: 'green',
  rejected: 'red',
  withdrawn: 'secondary',
} as const;

/**
 * H-14 Verilerim ve hesap silme. Kopya ve düzeltme isteği tek formdur; silme, sonucunu yazan ayrı
 * bir adımdır (?islem=sil). Veli, çocuğu adına buraya `?cocuk=<bağ>` ile gelir (A5).
 */
export default async function MyData({ searchParams }: Props) {
  const sp = await searchParams;
  await requireAccount();
  const child = sp.cocuk;
  const [t, f, viewer, d] = await Promise.all([
    getTranslations('guardian.data'),
    getFormatter(),
    api.me(),
    api.dataOverview(child),
  ]);
  const date = (v: string) =>
    f.dateTime(new Date(v), { day: 'numeric', month: 'long', year: 'numeric' });
  const here = child ? `${href('H-14')}?cocuk=${child}` : href('H-14');
  const header = <SiteHeader viewer={viewer} />;

  if (sp.islem === 'sil' && !d.erasureByGuardianOnly)
    return (
      <>
        {header}
        <main className={s.page}>
          <Kicker>{t('kicker')}</Kicker>
          <h1 className={s.title}>{t('eraseTitle')}</h1>
          <p className={s.body}>{t('eraseConsequence', { days: d.waitDays })}</p>
          {d.notices.competingWork && <p className={s.body}>{t('noticeCompeting')}</p>}
          <p className={s.body}>{t('noticeAnthology')}</p>
          {d.notices.openCase && <p className={s.body}>{t('noticeCase')}</p>}
          <Form
            action={dataRequestAction}
            submitAsLink
            submit={t('eraseSend')}
            secondary={<TextLink href={here}>{t('cancel')}</TextLink>}
          >
            <input type="hidden" name="kind" value="erase" />
            {child && <input type="hidden" name="child" value={child} />}
            <Group name="worksChoice" legend={t('worksChoice')}>
              <Check
                type="radio"
                name="worksChoice"
                value="keep_pen_name"
                label={t('keepWorks')}
                defaultChecked
              />
              <Check type="radio" name="worksChoice" value="remove" label={t('removeWorks')} />
            </Group>
            <Field
              name="password"
              label={t('password')}
              type="password"
              autoComplete="current-password"
              required
            />
          </Form>
        </main>
      </>
    );

  return (
    <>
      {header}
      <main className={s.page}>
        <Kicker>{d.forChild ? t('kickerChild', { child: d.forChild }) : t('kicker')}</Kicker>
        <h1 className={s.title}>{t('title')}</h1>
        {sp.talep && <p className={s.body}>{t('requested')}</p>}

        <h2 className={s.sectionTitle}>{t('holdTitle')}</h2>
        <ul className={s.plain}>
          {d.holdings.map((h) => (
            <li key={h} className={s.row}>
              {t(`hold.${h}`)}
            </li>
          ))}
        </ul>

        <h2 className={s.sectionTitle}>{t('consentsTitle')}</h2>
        {d.consents.length === 0 ? (
          <p className={s.small}>{t('noConsents')}</p>
        ) : (
          <ul className={s.plain}>
            {d.consents.map((c) => (
              <li key={c.id} className={s.card}>
                <span className={s.cardTitle}>{c.title}</span>
                <span className={s.small}>
                  {t('consentMeta', { version: c.version, date: date(c.grantedAt) })}
                </span>
                {c.revocable && (
                  <ConfirmAction
                    label={t('revoke')}
                    consequence={t('revokeConsequence')}
                    confirm={t('revokeConfirm')}
                    cancel={t('cancel')}
                    action={revokeConsentAction}
                  >
                    <input type="hidden" name="id" value={c.id} />
                  </ConfirmAction>
                )}
              </li>
            ))}
          </ul>
        )}
        {(d.forChild || d.erasureByGuardianOnly) && (
          <p className={s.small}>{t('childConsentNote')}</p>
        )}

        <h2 className={s.sectionTitle}>{t('requestsTitle')}</h2>
        {d.requests.length === 0 ? (
          <p className={s.small}>{t('noRequests')}</p>
        ) : (
          <ul className={s.plain}>
            {d.requests.map((r) => (
              <li key={r.id} className={s.card}>
                <span className={s.cardTitle}>
                  {t(`kind.${r.kind}`)}{' '}
                  <StatusLabel kind={RESULT_KIND[r.status]}>{t(`status.${r.status}`)}</StatusLabel>
                </span>
                <span className={s.small}>
                  {t('requestMeta', { date: date(r.requestedAt), due: date(r.dueAt) })}
                </span>
                {r.canWithdraw && (
                  <form action={withdrawRequestAction}>
                    <input type="hidden" name="id" value={r.id} />
                    <TextLink submit>{t('withdraw')}</TextLink>
                  </form>
                )}
              </li>
            ))}
          </ul>
        )}
        <Rule />

        <h2 className={s.sectionTitle}>{t('newTitle')}</h2>
        <Form action={dataRequestAction} submit={t('send')}>
          {child && <input type="hidden" name="child" value={child} />}
          <Group name="kind" legend={t('kindLegend')}>
            <Check
              type="radio"
              name="kind"
              value="export"
              label={t('kind.export')}
              defaultChecked
            />
            <Check type="radio" name="kind" value="rectify" label={t('kind.rectify')} />
          </Group>
          <Field name="detail" label={t('detail')} help={t('detailHelp')} maxLength={2000} />
          <Field
            name="password"
            label={t('password')}
            type="password"
            autoComplete="current-password"
            help={t('passwordHelp')}
            required
          />
        </Form>
        {d.erasureByGuardianOnly ? (
          <p className={s.small}>{t('eraseByGuardian')}</p>
        ) : (
          <p>
            <TextLink href={`${here}${child ? '&' : '?'}islem=sil`}>{t('eraseStart')}</TextLink>
          </p>
        )}
        {d.forChild && (
          <p>
            <TextLink href={href('V-01')}>{t('backToPanel')}</TextLink>
          </p>
        )}
      </main>
    </>
  );
}
