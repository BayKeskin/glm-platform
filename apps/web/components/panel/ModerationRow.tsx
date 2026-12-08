'use client';
import { TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { useState } from 'react';
import f from '@/components/forms/forms.module.css';
import s from '@/components/studio/studio.module.css';
import {
  commentBanAction,
  commentDecideAction,
  commentSafeguardingAction,
} from '@/lib/actions/panel';

const REASONS = [
  'personal_attack',
  'mockery',
  'faith_questioning',
  'personal_data',
  'age_inappropriate',
  'other',
] as const;

/**
 * Bir yorumun karar eylemleri. Yayımla asıl eylemdir; ret önce nedeni sorar; hak kaldırma ve koruma bildirimi
 * ikincil bağlantılardır ve süre ya da kısa not ister.
 */
export function ModerationRow({ commentId, version }: { commentId: string; version: number }) {
  const t = useTranslations('panel.comments');
  const [mode, setMode] = useState<null | 'reject' | 'ban' | 'safeguard'>(null);
  return (
    <div className={s.section}>
      <form action={commentDecideAction} className={s.actions}>
        <input type="hidden" name="commentId" value={commentId} />
        <input type="hidden" name="version" value={version} />
        <input type="hidden" name="decision" value="publish" />
        <TextLink submit>{t('publish')}</TextLink>
        <TextLink onClick={() => setMode(mode === 'reject' ? null : 'reject')}>
          {t('reject')}
        </TextLink>
        <TextLink onClick={() => setMode(mode === 'ban' ? null : 'ban')}>{t('ban')}</TextLink>
        <TextLink onClick={() => setMode(mode === 'safeguard' ? null : 'safeguard')}>
          {t('safeguard')}
        </TextLink>
      </form>
      {mode === 'reject' && (
        <form action={commentDecideAction} className={s.section}>
          <input type="hidden" name="commentId" value={commentId} />
          <input type="hidden" name="version" value={version} />
          <input type="hidden" name="decision" value="reject" />
          <fieldset className={s.step}>
            <legend className={s.small}>{t('reason')} *</legend>
            {REASONS.map((r) => (
              <label key={r} className={s.choiceHead}>
                <input type="radio" name="reason" value={r} required /> {t(`reason_${r}`)}
              </label>
            ))}
          </fieldset>
          <p className={s.small}>{t('rejectHelp')}</p>
          <TextLink submit>{t('rejectConfirm')}</TextLink>
        </form>
      )}
      {mode === 'ban' && (
        <form action={commentBanAction} className={s.section}>
          <input type="hidden" name="commentId" value={commentId} />
          <label className={s.small} htmlFor={`days-${commentId}`}>
            {t('banDays')}
          </label>
          <input
            id={`days-${commentId}`}
            name="days"
            type="number"
            min={1}
            max={3650}
            className={f.input}
          />
          <p className={s.small}>{t('banHelp')}</p>
          <TextLink submit>{t('banConfirm')}</TextLink>
        </form>
      )}
      {mode === 'safeguard' && (
        <form action={commentSafeguardingAction} className={s.section}>
          <input type="hidden" name="commentId" value={commentId} />
          <label className={s.small} htmlFor={`note-${commentId}`}>
            {t('safeguardNote')}
          </label>
          <textarea
            id={`note-${commentId}`}
            name="note"
            rows={3}
            maxLength={1000}
            className={f.area}
          />
          <TextLink submit>{t('safeguardConfirm')}</TextLink>
        </form>
      )}
    </div>
  );
}
