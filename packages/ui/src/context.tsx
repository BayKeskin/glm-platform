'use client';
import { type ComponentType, createContext, type ReactNode, useContext } from 'react';
import { defaultStrings, type UiStrings } from './strings.ts';

type LinkProps = {
  href: string;
  className?: string;
  children: ReactNode;
  'aria-current'?: 'page' | undefined;
  'aria-label'?: string;
  onClick?: () => void;
};
const PlainLink: ComponentType<LinkProps> = ({ children, ...p }) => <a {...p}>{children}</a>;

type Ui = { Link: ComponentType<LinkProps>; strings: UiStrings };
const Ctx = createContext<Ui>({ Link: PlainLink, strings: defaultStrings });

/** Web uygulaması kendi bağlantı bileşenini (next/link) ve çevrilmiş metinleri buradan verir. */
export function UiProvider(props: {
  Link?: ComponentType<LinkProps>;
  strings?: Partial<UiStrings>;
  children: ReactNode;
}) {
  return (
    <Ctx.Provider
      value={{ Link: props.Link ?? PlainLink, strings: { ...defaultStrings, ...props.strings } }}
    >
      {props.children}
    </Ctx.Provider>
  );
}
export const useUi = () => useContext(Ctx);
