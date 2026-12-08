import { TextLink } from '@qlm/ui';

/** Tek eylemli form: gizli alanlar ve ikincil bağlantı biçiminde gönder düğmesi. */
export function PostLink(props: {
  action: (data: FormData) => Promise<void>;
  fields: Record<string, string>;
  children: string;
}) {
  return (
    <form action={props.action}>
      {Object.entries(props.fields).map(([k, v]) => (
        <input key={k} type="hidden" name={k} value={v} />
      ))}
      <TextLink submit>{props.children}</TextLink>
    </form>
  );
}
