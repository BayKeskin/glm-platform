/** Yalnızca üst çubukta ve kapat/geri eylemlerinde simge vardır: tek çizgi, dolgusuz. */
export function LibraryIcon() {
  return (
    <svg
      width="26"
      height="26"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.5"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <rect x="3.5" y="4.5" width="4" height="15" />
      <rect x="7.5" y="4.5" width="4" height="15" />
      <path d="M13.4 6.3l3.4-.9 3.6 13.3-3.4.9z" />
      <path d="M5.5 8v2M9.5 8v2" />
    </svg>
  );
}
export function MenuIcon() {
  return (
    <svg
      width="26"
      height="26"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.5"
      strokeLinecap="round"
      aria-hidden="true"
    >
      <path d="M4 7h16M4 12h16M4 17h16" />
    </svg>
  );
}
