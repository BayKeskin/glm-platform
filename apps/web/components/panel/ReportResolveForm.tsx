'use client';
import type { ReportQueueItem } from '@qlm/contracts';
import { TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { useState } from 'react';
import { Check, Group, TextArea } from '@/components/forms/Field';
import { Form } from '@/components/forms/Form';
import { reportResolveAction } from '@/lib/actions/panel';

const OUTCOMES = ['dismissed', 'removed', 'changes_requested', 'board', 'legal'] as const;

/** Bir şikâyet dosyasının sonucu: açılır form; gerekçe zorunlu, şikâyet edene kısa yanıt isteğe bağlı. */
export function ReportResolveForm(props: {
  subjectType: ReportQueueItem['subjectType'];
  subjectId: string;
}) {
  const t = useTranslations('panel.reports');
  const [open, setOpen] = useState(false);
  if (!open) return <TextLink onClick={() => setOpen(true)}>{t('resolve')}</TextLink>;
  return (
    <Form
      action={reportResolveAction}
      submit={t('save')}
      secondary={<TextLink onClick={() => setOpen(false)}>{t('cancel')}</TextLink>}
    >
      <input type="hidden" name="subjectType" value={props.subjectType} />
      <input type="hidden" name="subjectId" value={props.subjectId} />
      <Group name="outcome" legend={`${t('outcome')} *`}>
        {OUTCOMES.filter((o) => o !== 'changes_requested' || props.subjectType === 'part').map(
          (o) => (
            <Check key={o} type="radio" name="outcome" value={o} label={t(`outcome_${o}`)} />
          ),
        )}
      </Group>
      <TextArea name="reason" label={`${t('reason')} *`} maxLength={2000} help={t('reasonHelp')} />
      <TextArea name="replyToReporter" label={t('replyToReporter')} maxLength={500} rows={2} />
    </Form>
  );
}
