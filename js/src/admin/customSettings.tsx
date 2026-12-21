import app from 'flarum/admin/app';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import type ExtensionPage from 'flarum/admin/components/ExtensionPage';
import RebuildSitemap from './components/RebuildSitemap';
import { isCachedMode, isOn } from './utils/settings';

/**
 * Settings that appear only when they apply, so they read the page's unsaved values.
 * They're keyed by their setting name so other extensions can replace or remove them;
 * Extend.Admin's customSetting() would give them random keys.
 */
export default function registerCustomSettings() {
  const registry = app.registry.for('fof-sitemap');

  if (app.forum.attribute('fof-sitemap.usersIndexAvailable')) {
    registry.registerSetting(
      Object.assign(
        function (this: ExtensionPage) {
          if (isOn(this.setting('fof-sitemap.excludeUsers')())) return null;

          return this.buildSettingComponent({
            setting: 'fof-sitemap.model.user.comments.minimum_item_threshold',
            type: 'number',
            label: app.translator.trans('fof-sitemap.admin.settings.listed.user_minimum'),
            help: app.translator.trans('fof-sitemap.admin.settings.listed.user_minimum_help'),
            min: 0,
            required: true,
          });
        },
        { section: 'profiles' }
      ),
      90,
      'fof-sitemap.model.user.comments.minimum_item_threshold'
    );
  }

  if (isExtensionEnabled('flarum-tags')) {
    registry.registerSetting(
      Object.assign(
        function (this: ExtensionPage) {
          if (isOn(this.setting('fof-sitemap.excludeTags')())) return null;

          return this.buildSettingComponent({
            setting: 'fof-sitemap.model.tags.discussion.minimum_item_threshold',
            type: 'number',
            label: app.translator.trans('fof-sitemap.admin.settings.listed.tag_minimum'),
            help: app.translator.trans('fof-sitemap.admin.settings.listed.tag_minimum_help'),
            min: 0,
            required: true,
          });
        },
        { section: 'tags' }
      ),
      70,
      'fof-sitemap.model.tags.discussion.minimum_item_threshold'
    );
  }

  registry.registerSetting(
    Object.assign(
      function (this: ExtensionPage) {
        if (!isCachedMode(this.setting('fof-sitemap.mode')())) return null;

        return this.buildSettingComponent({
          setting: 'fof-sitemap.frequency',
          type: 'select',
          options: {
            hourly: app.translator.trans('fof-sitemap.admin.settings.frequency.hourly'),
            'twice-daily': app.translator.trans('fof-sitemap.admin.settings.frequency.twice_daily'),
            daily: app.translator.trans('fof-sitemap.admin.settings.frequency.daily'),
          },
          label: app.translator.trans('fof-sitemap.admin.settings.build.frequency_label'),
        });
      },
      { section: 'build' }
    ),
    50,
    'fof-sitemap.frequency'
  );

  registry.registerSetting(
    // Builds run in the saved mode, so a mode chosen but not saved can't be built yet.
    Object.assign(
      function (this: ExtensionPage) {
        return isCachedMode(app.data.settings['fof-sitemap.mode']) ? <RebuildSitemap saving={this.loading} /> : null;
      },
      { section: 'build' }
    ),
    40,
    'fof-sitemap.rebuild'
  );
}
