import app from 'flarum/admin/app';
import Component, { type ComponentAttrs } from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import humanTime from 'flarum/common/helpers/humanTime';

export interface RebuildSitemapAttrs extends ComponentAttrs {
  /** Whether the page is saving settings, so a build could still run in the old mode. */
  saving?: boolean;
}

// Outlives the component, which is recreated each time its tab is opened again.
let rebuilding = false;

export default class RebuildSitemap extends Component<RebuildSitemapAttrs> {
  view() {
    const timestamp = app.data.settings['fof-sitemap.last_build_time'];

    return (
      <>
        {!!timestamp && (
          <div className="Form-group">
            <label>{app.translator.trans('fof-sitemap.admin.settings.build.last_build_time')}</label>
            <div className="helpText">{humanTime(new Date(parseInt(timestamp) * 1000))}</div>
          </div>
        )}

        <div className="Form-group">
          <Button className="Button" onclick={() => this.rebuild()} loading={rebuilding} disabled={rebuilding || this.attrs.saving}>
            {app.translator.trans('fof-sitemap.admin.settings.build.button')}
          </Button>
          <div className="helpText">{app.translator.trans('fof-sitemap.admin.settings.build.button_help')}</div>
        </div>
      </>
    );
  }

  rebuild() {
    rebuilding = true;

    app
      // The catch below shows its own alert instead of core's.
      .request({ method: 'DELETE', url: app.forum.attribute('apiUrl') + '/fof-sitemap/build', errorHandler: () => {} })
      .then(() => app.alerts.show({ type: 'success' }, app.translator.trans('fof-sitemap.admin.settings.build_success')))
      .catch((error: unknown) => {
        app.alerts.show({ type: 'error' }, app.translator.trans('fof-sitemap.admin.settings.build_error'));
        console.error('Sitemap build failed:', error);
      })
      .finally(() => {
        rebuilding = false;
        m.redraw();
      });
  }
}
