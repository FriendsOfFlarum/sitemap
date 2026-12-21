import app from 'flarum/admin/app';

/** The rule core's switch uses to show a setting as on. */
export function isOn(value: unknown): boolean {
  return !!value && value !== '0';
}

/** Whether the sitemap is built to files on a schedule rather than at each request. */
export function isCachedMode(mode: string | undefined): boolean {
  return mode !== 'run' || !app.forum.attribute('fof-sitemap.modeChoice');
}
