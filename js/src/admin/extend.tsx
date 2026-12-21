import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import Link from 'flarum/common/components/Link';
import extractText from 'flarum/common/utils/extractText';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import registerCustomSettings from './customSettings';
import { isCachedMode } from './utils/settings';

const usersListed = () => !!app.forum.attribute('fof-sitemap.usersIndexAvailable');
const tagsListed = () => isExtensionEnabled('flarum-tags');

/** Whether a custom setting registered in customSettings.tsx is still there, not removed or replaced by another extension. */
const registered = (key: string) =>
  (app.registry.getSettings('fof-sitemap') ?? []).some((setting) => typeof setting === 'function' && setting.setting === key);

const indexItem = (key: string, section: string, label: string, help?: string, visible: () => boolean = () => true) => ({
  id: `fof-sitemap-${key}`,
  section,
  label: extractText(app.translator.trans(label)),
  help: help ? extractText(app.translator.trans(help)) : undefined,
  visible: () => registered(key) && visible(),
});

const savedCachedMode = () => isCachedMode(app.data.settings['fof-sitemap.mode']);

export default [
  new Extend.Admin()
    .tab(() => ({ id: 'listed', label: app.translator.trans('fof-sitemap.admin.settings.listed.heading'), icon: 'fas fa-list' }), 30)
    .tab(() => ({ id: 'build', label: app.translator.trans('fof-sitemap.admin.settings.build.heading'), icon: 'fas fa-cogs' }), 20)
    .tab(() => ({ id: 'advanced', label: app.translator.trans('fof-sitemap.admin.tabs.advanced'), icon: 'fas fa-sliders-h' }), 10)
    .section(
      () =>
        usersListed()
          ? { id: 'profiles', tab: 'listed', icon: 'fas fa-user', label: app.translator.trans('fof-sitemap.admin.sections.profiles') }
          : null,
      20
    )
    .section(
      () =>
        tagsListed() ? { id: 'tags', tab: 'listed', icon: 'fas fa-tags', label: app.translator.trans('fof-sitemap.admin.sections.tags') } : null,
      10
    )
    .section(() => ({ id: 'build', tab: 'build', icon: 'fas fa-sitemap', label: app.translator.trans('fof-sitemap.admin.sections.build') }))
    .section(
      () => ({
        id: 'hints',
        tab: 'advanced',
        icon: 'fas fa-info-circle',
        label: app.translator.trans('fof-sitemap.admin.sections.hints'),
      }),
      20
    )
    .section(
      () => ({
        id: 'performance',
        tab: 'advanced',
        icon: 'fas fa-tachometer-alt',
        label: app.translator.trans('fof-sitemap.admin.sections.performance'),
      }),
      10
    )
    .setting(
      () =>
        usersListed()
          ? {
              setting: 'fof-sitemap.excludeUsers',
              type: 'switch',
              label: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_users'),
              help: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_users_help'),
              section: 'profiles',
            }
          : null,
      100
    )
    .setting(
      () =>
        tagsListed()
          ? {
              setting: 'fof-sitemap.excludeTags',
              type: 'switch',
              label: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_tags'),
              help: app.translator.trans('fof-sitemap.admin.settings.listed.exclude_tags_help'),
              section: 'tags',
            }
          : null,
      80
    )
    .setting(
      () =>
        app.forum.attribute('fof-sitemap.modeChoice')
          ? {
              setting: 'fof-sitemap.mode',
              type: 'select',
              options: {
                run: app.translator.trans('fof-sitemap.admin.settings.modes.runtime'),
                'multi-file': app.translator.trans('fof-sitemap.admin.settings.modes.multi_file'),
              },
              label: app.translator.trans('fof-sitemap.admin.settings.build.mode_label'),
              help: app.translator.trans('fof-sitemap.admin.settings.build.mode_help', {
                a: <Link href="https://docs.flarum.org/console#schedulerun" external target="_blank" />,
              }),
              section: 'build',
            }
          : null,
      60
    )
    .setting(
      () => ({
        setting: 'fof-sitemap.include_priority',
        type: 'switch',
        label: app.translator.trans('fof-sitemap.admin.settings.include_priority'),
        help: app.translator.trans('fof-sitemap.admin.settings.include_priority_help'),
        section: 'hints',
      }),
      30
    )
    .setting(
      () => ({
        setting: 'fof-sitemap.include_changefreq',
        type: 'switch',
        label: app.translator.trans('fof-sitemap.admin.settings.include_changefreq'),
        help: app.translator.trans('fof-sitemap.admin.settings.include_changefreq_help'),
        section: 'hints',
      }),
      20
    )
    .setting(
      () => ({
        setting: 'fof-sitemap.riskyPerformanceImprovements',
        type: 'switch',
        label: app.translator.trans('fof-sitemap.admin.settings.risky_performance_improvements'),
        help: app.translator.trans('fof-sitemap.admin.settings.risky_performance_improvements_help'),
        section: 'performance',
      }),
      10
    )
    .generalIndexItems('settings', () => [
      indexItem(
        'fof-sitemap.model.user.comments.minimum_item_threshold',
        'profiles',
        'fof-sitemap.admin.settings.listed.user_minimum',
        'fof-sitemap.admin.settings.listed.user_minimum_help'
      ),
      indexItem(
        'fof-sitemap.model.tags.discussion.minimum_item_threshold',
        'tags',
        'fof-sitemap.admin.settings.listed.tag_minimum',
        'fof-sitemap.admin.settings.listed.tag_minimum_help'
      ),
      indexItem('fof-sitemap.frequency', 'build', 'fof-sitemap.admin.settings.build.frequency_label', undefined, savedCachedMode),
      indexItem(
        'fof-sitemap.rebuild',
        'build',
        'fof-sitemap.admin.settings.build.button',
        'fof-sitemap.admin.settings.build.button_help',
        savedCachedMode
      ),
    ]),

  // Runs with this extension's extenders, so before those of extensions that load after it and change these settings.
  { extend: () => app.beforeMount(registerCustomSettings) },
];
