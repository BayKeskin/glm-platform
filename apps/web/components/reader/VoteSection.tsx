import { href, type VoteView } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import { getFormatter, getTranslations } from 'next-intl/server';
import { Scale } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { voteAction, voteWithdrawAction } from '@/lib/actions/engagement';
import s from './engagement.module.css';

/** O-07 Oy formu: bölüm sonunda, `#oy`. Formun açık ya da kapalı olmasına sunucu karar verir. */
export async function VoteSection(props: {
  vote: VoteView;
  partId: string;
  workId: string;
  partNo: number;
}) {
  const { vote } = props;
  const [t, f] = await Promise.all([getTranslations('vote'), getFormatter()]);
  const hidden = (
    <>
      <input type="hidden" name="partId" value={props.partId} />
      <input type="hidden" name="workId" value={props.workId} />
      <input type="hidden" name="partNo" value={props.partNo} />
    </>
  );
  const mine = vote.mine;
  const open = vote.gate === 'open';

  return (
    <section id="oy" className={s.block} aria-labelledby="oy-baslik">
      <h2 id="oy-baslik" className={s.heading}>
        {t('title')}
      </h2>

      {mine && (
        <>
          <p className={s.text}>
            {mine.like
              ? t('mineLike')
              : t('mine', {
                  theme: mine.theme ?? 0,
                  thought: mine.thought ?? 0,
                  recommend: mine.recommend ?? 0,
                })}{' '}
            {mine.changeableUntil
              ? t('changeUntil', {
                  time: f.dateTime(new Date(mine.changeableUntil), {
                    day: 'numeric',
                    month: 'long',
                    hour: '2-digit',
                    minute: '2-digit',
                  }),
                })
              : t('locked')}
          </p>
          {mine.changeableUntil && open && (
            <Form action={voteAction} submit={t('change')} submitAsLink>
              {hidden}
              {mine.like ? (
                <input type="hidden" name="like" value="on" />
              ) : (
                <ScaleSet t={t} mine={mine} />
              )}
            </Form>
          )}
          <form action={voteWithdrawAction}>
            {hidden}
            <TextLink submit>{t('withdraw')}</TextLink>
          </form>
        </>
      )}

      {!mine && open && (
        <>
          <p className={s.small}>{vote.mode === 'like' ? t('likeIntro') : t('intro')}</p>
          <Form action={voteAction} submit={vote.mode === 'like' ? t('like') : t('send')}>
            {hidden}
            {vote.mode === 'like' ? (
              <input type="hidden" name="like" value="on" />
            ) : (
              <ScaleSet t={t} mine={null} />
            )}
          </Form>
        </>
      )}

      {!mine && !open && (
        <>
          <p className={s.muted}>{t(`gate_${vote.gate}`, { limit: vote.limit ?? 0 })}</p>
          {vote.gate === 'guest' && (
            <div>
              <TextLink href={href('H-10')}>{t('login')}</TextLink>
            </div>
          )}
          {vote.gate === 'category_full' && (
            <ul className={s.list}>
              {vote.previous.map((p) => (
                <li key={p.partId} className={s.item}>
                  <TextLink href={href('O-06', { workId: p.workId, partNo: p.partNo })}>
                    {t('previousItem', { title: p.workTitle, no: p.partNo })}
                  </TextLink>
                  <form action={voteWithdrawAction}>
                    <input type="hidden" name="partId" value={p.partId} />
                    <input type="hidden" name="workId" value={props.workId} />
                    <input type="hidden" name="partNo" value={props.partNo} />
                    <TextLink submit>{t('withdraw')}</TextLink>
                  </form>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </section>
  );
}

function ScaleSet(props: {
  t: Awaited<ReturnType<typeof getTranslations>>;
  mine: VoteView['mine'];
}) {
  const { t, mine } = props;
  return (
    <>
      <Scale
        name="theme"
        legend={`${t('q_theme')} *`}
        low={t('low')}
        high={t('high')}
        defaultValue={mine?.theme}
      />
      <Scale
        name="thought"
        legend={`${t('q_thought')} *`}
        low={t('low')}
        high={t('high')}
        defaultValue={mine?.thought}
      />
      <Scale
        name="recommend"
        legend={`${t('q_recommend')} *`}
        low={t('low')}
        high={t('high')}
        defaultValue={mine?.recommend}
      />
    </>
  );
}
