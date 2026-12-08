'use client';
import { PrimaryButton, TextLink } from '@qlm/ui';
import { useTranslations } from 'next-intl';
import { createContext, type ReactNode, useActionState, useContext } from 'react';
import type { FormState } from '@/lib/form';
import s from './forms.module.css';

const Ctx = createContext<NonNullable<FormState>>({});

/**
 * Sunucu eylemine bağlı form. Eylem FormState döndürür: genel ileti, alan altı uyarılar ve
 * yeniden doldurulacak değerler. Ekranın tek asıl eylemi `submit` etiketiyle burada çizilir.
 */
export function Form(props: {
  action: (prev: FormState, data: FormData) => Promise<FormState>;
  /** true: gönder düğmesi ikincil (altı çizili) çizilir; ekranda başka asıl eylem varsa. */
  submitAsLink?: boolean;
  /** Boşsa form yalnızca ikincil eylem taşır (ekranın asıl düğmesi başka formdadır). */
  submit?: string;
  children: ReactNode;
  /** İkincil eylemler (bağlantılar) düğmenin yanında. */
  secondary?: ReactNode;
}) {
  const [state, run] = useActionState(props.action, null);
  const t = useTranslations('account.notice');
  return (
    <Ctx.Provider value={state ?? {}}>
      <form action={run} className={s.form} noValidate>
        {state?.message && (
          <p role="alert" className={s.alert}>
            {state.message}
          </p>
        )}
        {state?.notice && <p className={s.notice}>{t(state.notice)}</p>}
        {state?.reveal && (
          <p role="status" className={s.notice}>
            {state.reveal.label} <code className={s.reveal}>{state.reveal.value}</code>
          </p>
        )}
        {props.children}
        <div className={s.actions}>
          {props.submit &&
            (props.submitAsLink ? (
              <TextLink submit>{props.submit}</TextLink>
            ) : (
              <PrimaryButton type="submit">{props.submit}</PrimaryButton>
            ))}
          {props.secondary}
        </div>
      </form>
    </Ctx.Provider>
  );
}

export const useFormState = () => useContext(Ctx);

/** Eylemin döndürdüğü öneriler (ör. rumuz) için bağlantı satırı. */
export function Suggestions({ label }: { label: string }) {
  const { suggestions } = useFormState();
  if (!suggestions?.length) return null;
  return (
    <p className={s.help}>
      {label} {suggestions.join(', ')}
    </p>
  );
}
