import { type CommentsPage, href } from '@qlm/contracts';
import { StatusLabel, TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { blockAction, commentAction, commentDeleteAction } from '@/lib/actions/engagement';
import { ConfirmAction } from './ConfirmAction';
import s from './engagement.module.css';

/** O-08 Yorumlar ve yorum formu: bölüm sonunda, `#yorumlar`. */
export async function CommentsSection(props: {
  page: CommentsPage;
  partId: string;
  workId: string;
  partNo: number;
}) {
  const { page } = props;
  const [t, f] = await Promise.all([getTranslations('comments'), getFormatter()]);
  const day = (d: string) =>
    f.dateTime(new Date(`${d}T12:00:00Z`), { day: 'numeric', month: 'long' });
  const path = href('O-06', { workId: props.workId, partNo: props.partNo });
  const mine = page.items.find((c) => c.mine);
  const open = page.gate === 'open';
  const hidden = (
    <>
      <input type="hidden" name="partId" value={props.partId} />
      <input type="hidden" name="workId" value={props.workId} />
      <input type="hidden" name="partNo" value={props.partNo} />
    </>
  );

  return (
    <section id="yorumlar" className={s.block} aria-labelledby="yorum-baslik">
      <h2 id="yorum-baslik" className={s.heading}>
        {t('title')}
      </h2>
      <p className={s.small}>{t('intro')}</p>

      {page.items.length === 0 ? (
        <p className={s.muted}>{t('empty')}</p>
      ) : (
        <ul className={s.list}>
          {page.items.map((c) => (
            <li key={c.id} className={s.item}>
              {c.liked && (
                <div>
                  <div className={s.label}>{t('liked')}</div>
                  <p className={s.text}>{c.liked}</p>
                </div>
              )}
              {c.improvable && (
                <div>
                  <div className={s.label}>{t('improvable')}</div>
                  <p className={s.text}>{c.improvable}</p>
                </div>
              )}
              <div className={s.meta}>
                <span>{t('meta', { pen: c.penName, date: day(c.createdAt) })}</span>
                {c.status === 'pending' && <StatusLabel kind="yellow">{t('pending')}</StatusLabel>}
                {c.status === 'rejected' && <StatusLabel kind="red">{t('rejected')}</StatusLabel>}
                {c.mine ? (
                  <ConfirmAction
                    label={t('delete')}
                    consequence={t('deleteConsequence')}
                    confirm={t('deleteConfirm')}
                    cancel={t('cancel')}
                    action={commentDeleteAction}
                  >
                    {hidden}
                  </ConfirmAction>
                ) : (
                  <>
                    <TextLink href={`${href('O-09')}?tur=comment&id=${c.id}`}>
                      {t('report')}
                    </TextLink>
                    <form action={blockAction}>
                      <input type="hidden" name="penName" value={c.penName} />
                      <input type="hidden" name="on" value="1" />
                      <input type="hidden" name="back" value={path} />
                      <TextLink submit>{t('hide')}</TextLink>
                    </form>
                  </>
                )}
              </div>
              {c.status === 'pending' && c.mine && <p className={s.small}>{t('pendingNote')}</p>}
              {c.status === 'rejected' && c.reason && (
                <p className={s.small}>{t('reason', { reason: c.reason })}</p>
              )}
              {c.reply && (
                <div className={s.reply}>
                  <div className={s.label}>{t('reply')}</div>
                  <p className={s.text}>{c.reply.body}</p>
                  <div className={s.small}>
                    {t('meta', { pen: c.reply.penName, date: day(c.reply.createdAt) })}
                  </div>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}

      {open ? (
        <>
          <h3 className={s.heading}>{t(mine ? 'formEdit' : 'formTitle')}</h3>
          {page.childWork && <p className={s.small}>{t('childReminder')}</p>}
          {mine && <p className={s.small}>{t('editNote')}</p>}
          <Form action={commentAction} submit={t(mine ? 'edit' : 'send')} submitAsLink>
            {hidden}
            <TextArea
              name="liked"
              label={t('liked')}
              maxLength={page.maxChars}
              help={t('limit', { max: page.maxChars })}
              defaultValue={mine?.liked}
            />
            <TextArea
              name="improvable"
              label={t('improvable')}
              maxLength={page.maxChars}
              help={t('atLeast')}
              defaultValue={mine?.improvable}
            />
          </Form>
        </>
      ) : (
        <>
          <p className={s.muted}>
            {page.gate === 'banned' && page.bannedUntil
              ? t('gate_banned_until', { date: day(page.bannedUntil) })
              : t(`gate_${page.gate}`)}
          </p>
          {page.gate === 'guest' && (
            <div>
              <TextLink href={href('H-10')}>{t('login')}</TextLink>
            </div>
          )}
        </>
      )}
    </section>
  );
}
