import app from 'flarum/admin/app';
import ExtensionPage from 'flarum/admin/components/ExtensionPage';
import Button from 'flarum/common/components/Button';
import humanTime from 'flarum/common/helpers/humanTime';
import Link from 'flarum/common/components/Link';
import type Mithril from 'mithril';

export default class SitemapSettingsPage extends ExtensionPage {
  loading: boolean = false;

  content() {
    const currentMode = this.setting('fof-sitemap.mode')();

    // Change setting value client-side so the Select reflects which option is effectively used
    if (currentMode === 'cache' || currentMode === 'cache-disk') {
      this.setting('fof-sitemap.mode')('multi-file');
    }

    return (
      <div className="ExtensionPage-settings FoFSitemapSettingsPage">
        <div className="container">
          {this.renderListedSection()}
          {this.renderBuildSection()}
          {this.renderAdvancedOptions()}

          {this.submitButton()}
        </div>
      </div>
    );
  }

  renderListedSection() {
    const hasUsersIndex = app.forum.attribute('fof-sitemap.usersIndexAvailable');
    const hasTags = app.initializers.has('flarum-tags');

    if (!hasUsersIndex && !hasTags) return null;

    return (
      <>
        <h3>{app.translator.trans('fof-sitemap.admin.settings.listed.heading')}</h3>

        <div className="Form">
          {hasUsersIndex && this.renderUserSettings()}

          {hasTags && (
            <>
              {this.buildSettingComponent({
                type: 'switch',
                setting: 'fof-sitemap.excludeTags',
                label: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_tags'),
                help: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_tags_help'),
              })}

              {!this.isOn(this.setting('fof-sitemap.excludeTags')()) &&
                this.buildSettingComponent({
                  type: 'number',
                  setting: 'fof-sitemap.model.tags.discussion.minimum_item_threshold',
                  label: app.translator.trans('fof-sitemap.admin.settings.listed.tag_minimum'),
                  help: app.translator.trans('fof-sitemap.admin.settings.listed.tag_minimum_help'),
                  min: 0,
                  required: true,
                })}
            </>
          )}
        </div>

        <hr />
      </>
    );
  }

  /** Other extensions can override this to replace the profile options. */
  renderUserSettings(): Mithril.Children {
    return (
      <>
        {this.buildSettingComponent({
          type: 'switch',
          setting: 'fof-sitemap.excludeUsers',
          label: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_users'),
          help: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_users_help'),
        })}

        {!this.isOn(this.setting('fof-sitemap.excludeUsers')()) &&
          this.buildSettingComponent({
            type: 'number',
            setting: 'fof-sitemap.model.user.comments.minimum_item_threshold',
            label: app.translator.trans('fof-sitemap.admin.settings.listed.user_minimum'),
            help: app.translator.trans('fof-sitemap.admin.settings.listed.user_minimum_help'),
            min: 0,
            required: true,
          })}
      </>
    );
  }

  renderBuildSection() {
    const hasModeChoice = app.forum.attribute('fof-sitemap.modeChoice');
    const cached = this.isCachedMode(this.setting('fof-sitemap.mode')());
    const lastBuildTime = this.formatLastBuildTime();

    return (
      <>
        <h3>{app.translator.trans('fof-sitemap.admin.settings.build.heading')}</h3>

        <div className="Form">
          {hasModeChoice &&
            this.buildSettingComponent({
              type: 'select',
              setting: 'fof-sitemap.mode',
              options: {
                run: app.translator.trans('fof-sitemap.admin.settings.modes.runtime'),
                'multi-file': app.translator.trans('fof-sitemap.admin.settings.modes.multi_file'),
              },
              label: app.translator.trans('fof-sitemap.admin.settings.build.mode_label'),
              help: app.translator.trans('fof-sitemap.admin.settings.build.mode_help', {
                a: <Link href="https://docs.flarum.org/console#schedulerun" external target="_blank" />,
              }),
            })}

          {cached && (
            <>
              {this.buildSettingComponent({
                type: 'select',
                setting: 'fof-sitemap.frequency',
                options: {
                  hourly: app.translator.trans('fof-sitemap.admin.settings.frequency.hourly'),
                  'twice-daily': app.translator.trans('fof-sitemap.admin.settings.frequency.twice_daily'),
                  daily: app.translator.trans('fof-sitemap.admin.settings.frequency.daily'),
                },
                label: app.translator.trans('fof-sitemap.admin.settings.build.frequency_label'),
              })}
            </>
          )}

          {/* Builds run in the saved mode, so a mode chosen but not saved can't be built yet. */}
          {this.isCachedMode(app.data.settings['fof-sitemap.mode']) && (
            <>
              {lastBuildTime && (
                <div className="Form-group">
                  <label>{app.translator.trans('fof-sitemap.admin.settings.build.last_build_time')}</label>
                  <div className="helpText">{lastBuildTime}</div>
                </div>
              )}

              <div className="Form-group">
                <Button className="Button" onclick={() => this.buildSitemap()} loading={this.loading} disabled={this.loading}>
                  {app.translator.trans('fof-sitemap.admin.settings.build.button')}
                </Button>
                <div className="helpText">{app.translator.trans('fof-sitemap.admin.settings.build.button_help')}</div>
              </div>
            </>
          )}
        </div>

        <hr />
      </>
    );
  }

  renderAdvancedOptions() {
    return (
      <>
        <h3>{app.translator.trans('fof-sitemap.admin.settings.advanced_options_label')}</h3>

        <div className="Form">
          {this.buildSettingComponent({
            type: 'switch',
            setting: 'fof-sitemap.riskyPerformanceImprovements',
            label: app.translator.trans('fof-sitemap.admin.settings.risky_performance_improvements'),
            help: app.translator.trans('fof-sitemap.admin.settings.risky_performance_improvements_help'),
          })}

          {this.buildSettingComponent({
            type: 'switch',
            setting: 'fof-sitemap.include_priority',
            label: app.translator.trans('fof-sitemap.admin.settings.include_priority'),
            help: app.translator.trans('fof-sitemap.admin.settings.include_priority_help'),
          })}

          {this.buildSettingComponent({
            type: 'switch',
            setting: 'fof-sitemap.include_changefreq',
            label: app.translator.trans('fof-sitemap.admin.settings.include_changefreq'),
            help: app.translator.trans('fof-sitemap.admin.settings.include_changefreq_help'),
          })}
        </div>
      </>
    );
  }

  /** The rule core's switch uses to show a setting as on. */
  isOn(value: unknown): boolean {
    return !!value && value !== '0';
  }

  buildSitemap() {
    this.loading = true;

    app
      .request({
        method: 'DELETE',
        url: app.forum.attribute('apiUrl') + '/fof-sitemap/build',
      })
      .then(() => {
        app.alerts.show({ type: 'success' }, app.translator.trans('fof-sitemap.admin.settings.build_success'));

        // Note: The last build time will be updated by the Generator when it completes
        // To see the updated time, refresh the page after the job finishes
      })
      .catch((error) => {
        app.alerts.show({ type: 'error' }, app.translator.trans('fof-sitemap.admin.settings.build_error'));
        console.error('Sitemap build failed:', error);
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  isCachedMode(mode: string | undefined): boolean {
    const forceCached = !app.forum.attribute('fof-sitemap.modeChoice');
    return mode !== 'run' || forceCached;
  }

  formatLastBuildTime() {
    const timestamp = app.data.settings['fof-sitemap.last_build_time'];
    if (!timestamp) return null;

    const date = new Date(parseInt(timestamp) * 1000);
    return humanTime(date);
  }
}
