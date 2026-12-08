'use client';
import { useId } from 'react';
import { useFormState } from './Form';
import s from './forms.module.css';

/** Etiketli giriş alanı; alan altı uyarı ve yardım metni erişilebilir biçimde bağlanır. */
export function Field(props: {
  name: string;
  label: string;
  type?: 'text' | 'email' | 'password' | 'number' | 'time' | 'tel' | 'datetime-local' | 'date';
  defaultValue?: string | number | null;
  help?: string;
  autoComplete?: string;
  inputMode?: 'numeric' | 'text' | 'email' | 'tel';
  maxLength?: number;
  min?: number;
  max?: number;
  required?: boolean;
  disabled?: boolean;
}) {
  const id = useId();
  const { fields, values } = useFormState();
  const err = fields?.[props.name];
  // Parolalar hiçbir durumda yeniden doldurulmaz.
  const initial =
    props.type === 'password' ? undefined : (values?.[props.name] ?? props.defaultValue ?? '');
  const note = err ? `${id}-e` : props.help ? `${id}-h` : undefined;
  return (
    <div className={s.field}>
      <label htmlFor={id} className={s.label}>
        {props.label}
      </label>
      <input
        id={id}
        name={props.name}
        type={props.type ?? 'text'}
        defaultValue={initial}
        key={values?.[props.name]}
        autoComplete={props.autoComplete}
        inputMode={props.inputMode}
        maxLength={props.maxLength}
        min={props.min}
        max={props.max}
        required={props.required}
        disabled={props.disabled}
        aria-invalid={err ? true : undefined}
        aria-describedby={note}
        className={s.input}
      />
      {err ? (
        <p id={`${id}-e`} className={s.error}>
          {err}
        </p>
      ) : props.help ? (
        <p id={`${id}-h`} className={s.help}>
          {props.help}
        </p>
      ) : null}
    </div>
  );
}

export function Select(props: {
  name: string;
  label: string;
  options: { value: string; label: string }[];
  defaultValue?: string;
  help?: string;
}) {
  const id = useId();
  const { fields, values } = useFormState();
  const err = fields?.[props.name];
  return (
    <div className={s.field}>
      <label htmlFor={id} className={s.label}>
        {props.label}
      </label>
      <select
        id={id}
        name={props.name}
        defaultValue={values?.[props.name] ?? props.defaultValue}
        key={values?.[props.name]}
        aria-invalid={err ? true : undefined}
        className={s.input}
      >
        {props.options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
      {err ? (
        <p className={s.error}>{err}</p>
      ) : props.help ? (
        <p className={s.help}>{props.help}</p>
      ) : null}
    </div>
  );
}

/** Tek kutu (onay ya da seçenek). */
export function Check(props: {
  name: string;
  value?: string;
  label: string;
  defaultChecked?: boolean;
  disabled?: boolean;
  /** Ekran okuyucuya özel ad (tablo hücrelerinde etiketi gizlemek için). */
  hideLabel?: boolean;
  type?: 'checkbox' | 'radio';
}) {
  const id = useId();
  return (
    <label htmlFor={id} className={s.check}>
      <input
        id={id}
        type={props.type ?? 'checkbox'}
        name={props.name}
        value={props.value ?? 'on'}
        defaultChecked={props.defaultChecked}
        disabled={props.disabled}
      />
      <span className={props.hideLabel ? s.srOnly : undefined}>{props.label}</span>
    </label>
  );
}

/** Kutu ya da seçenek grubu; başlığı bir fieldset açıklamasıdır. */
export function Group(props: { name: string; legend: string; children: React.ReactNode }) {
  const { fields } = useFormState();
  const err = fields?.[props.name];
  return (
    <fieldset className={s.group}>
      <legend className={s.label}>{props.legend}</legend>
      {props.children}
      {err && <p className={s.error}>{err}</p>}
    </fieldset>
  );
}

/** Çok satırlı alan: yorum ve açıklama. Karakter sınırı tarayıcıda da uygulanır. */
export function TextArea(props: {
  name: string;
  label: string;
  help?: string;
  maxLength?: number;
  defaultValue?: string | null;
  rows?: number;
}) {
  const id = useId();
  const { fields, values } = useFormState();
  const err = fields?.[props.name];
  const note = err ? `${id}-e` : props.help ? `${id}-h` : undefined;
  return (
    <div className={s.field}>
      <label htmlFor={id} className={s.label}>
        {props.label}
      </label>
      <textarea
        id={id}
        name={props.name}
        rows={props.rows ?? 3}
        maxLength={props.maxLength}
        defaultValue={values?.[props.name] ?? props.defaultValue ?? ''}
        key={values?.[props.name]}
        aria-invalid={err ? true : undefined}
        aria-describedby={note}
        className={s.area}
      />
      {err ? (
        <p id={`${id}-e`} className={s.error}>
          {err}
        </p>
      ) : props.help ? (
        <p id={`${id}-h`} className={s.help}>
          {props.help}
        </p>
      ) : null}
    </div>
  );
}

/** 1-5 arası puan: yatay seçenek grubu; uçlarda "hiç" ve "çok". */
export function Scale(props: {
  name: string;
  legend: string;
  low: string;
  high: string;
  defaultValue?: number | null;
}) {
  const { fields } = useFormState();
  const err = fields?.[props.name];
  return (
    <fieldset className={s.scale}>
      <legend className={s.label}>{props.legend}</legend>
      <div className={s.scaleRow}>
        <span className={s.help}>{props.low}</span>
        {[1, 2, 3, 4, 5].map((n) => (
          <label key={n} className={s.scaleOption}>
            <input
              type="radio"
              name={props.name}
              value={n}
              defaultChecked={props.defaultValue === n}
              required
            />
            <span>{n}</span>
          </label>
        ))}
        <span className={s.help}>{props.high}</span>
      </div>
      {err && <p className={s.error}>{err}</p>}
    </fieldset>
  );
}
