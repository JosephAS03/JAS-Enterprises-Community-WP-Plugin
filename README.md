# JAS Server Profiles WordPress Plugin

Install `jas-server-profiles.zip` from [GitHub Releases](https://github.com/JosephAS03/JAS-Enterprises-Community-WP-Plugin/releases) using **Plugins > Add New Plugin > Upload Plugin**. For an existing install, replace the current plugin so the folder stays `jas-server-profiles`.

The plugin checks the latest stable GitHub release through the WordPress updater. WordPress manages the update schedule and automatic installations. To check immediately, open **Plugins > Installed Plugins** and select **Check for updates** in the **JAS Server Profiles** row. If an update is available, use WordPress's **Update now** link. On older versions without this action, upload the latest release ZIP and choose **Replace current with uploaded**. This replaces the plugin files without deleting its database settings. Host-level update restrictions still apply.

To opt out of the plugin's automatic update default, add `define('JAS_SP_AUTO_UPDATES', false);` to `wp-config.php` and leave auto-updates disabled for the plugin in **Plugins**.

To publish an update, increase `Version` and `JAS_SP_VERSION` to the same value in `jas-server-profiles.php` and push to `main`. You can also push a matching `vX.Y.Z` tag. GitHub Actions lints the PHP, tests the updater, and attaches the installable ZIP to the release.

For a manual file upload, the install path is:

```text
wp-content/plugins/jas-server-profiles
```

Activate **JAS Server Profiles**, then open **Server Profiles** in wp-admin.

On **Server Dashboard > Chat Logs**, admins can read message text, expand edit history, filter by edited or deleted status, and export the synced records to CSV. Use the matching bot update with Discord's **Message Content Intent** enabled. Archived text remains visible after a Discord deletion; text never captured by the bot is marked unavailable. If an archive has more records waiting to be imported, use **Pull Chat Logs** again to continue.

On **Server Dashboard > Points > Recover missed points**, select up to 14 completed UTC days, optional Discord user or channel IDs, and preview possible missing awards. Weekly bonuses are only evaluated in a server-wide scan. Review the candidates before awarding them: scans use the current rules and the bot's available award history, not proof of every historical transaction. Awards are added to the WordPress points ledger, and repeating a recovery does not grant the same recovery award twice.

With **All time**, use **Scan earlier batch** to work backward through the server's readable history until its creation date. Older candidates without retained award history are labeled **Needs review**, are excluded from bulk selection, and require explicit confirmation. Reduce the batch size or narrow the channel if a scan reaches the Discord fetch limit. Inaccessible and uncaptured deleted messages cannot be recovered.

The plugin automatically creates these pages on activation, and WordPress admins can recreate or delete them later from **Server Profiles > Shortcode Pages**:

- `/community-login/`
- `/server-profile/`
- `/server-dashboard/`

## Fonts

The public GitHub ZIP uses the front end's fallback fonts. For a site that has its own Ginto font files, place them in `jas-server-profiles/fonts` under the WordPress uploads directory. WordPress plugin updates replace the plugin folder, so the uploads directory is the persistent location. The plugin also recognizes these filenames in a local `fonts` folder for existing manual installations:

- `Ginto Regular`
- `Ginto Medium`
- `Ginto Bold`
- `Ginto Nord Regular`
- `Ginto Nord Black`

## What It Provides

- Profile storage keyed by Discord user ID
- Points records and point-change log
- Community selectable role groups
- Role options where one selected option can contain multiple Discord role IDs
- Auto-add rules for inherited roles
- New member join defaults
- REST endpoints for the Discord bot
- Discord OAuth login/register
- Members-only site access
- Front-end admin management dashboard for WordPress admins or configured Discord admin roles
- Bulk action audit records
- `[jas_server_profile]` shortcode

Role options include visual **Locked** and **Default** controls to show staff-managed/default roles without allowing users to toggle them from the site.

## Bot REST Token

The plugin generates a shared token on activation. Copy it from **Server Profiles** into the Discord bot's `WORDPRESS_API_TOKEN`.

The bot sends it as:

```text
x-jas-bot-token: shared-token
```

## Discord Login

Create an OAuth2 app in the Discord Developer Portal and add this redirect URL:

```text
https://your-site.com/?jas_discord_oauth=1
```

Then enter the Discord OAuth Client ID and Client Secret in **Server Profiles** or in the front-end dashboard.

Users can sign in or create an account with Discord through:

```text
[jas_discord_login]
```

The generated `/community-login/` page is Discord-only for public users. Add `?wplogin=1` or `&wplogin=1` to that page URL to show the basic WordPress login fallback for administrators.

After Discord sign-in, WordPress asks the bot to assign the existing `Community` role to the authenticated Discord account. The account must already belong to the server. Use the same Discord Guild ID in WordPress and WispByte, and configure the Bot API URL and token. **Last Community Role Sync** under **Server Profiles > Bot Sync Settings** shows the latest assignment result.

## Front-End Dashboard

Create a private management page and add:

```text
[jas_server_dashboard]
```

WordPress admins can access it automatically. Discord users can access it when their Discord account has one of the role IDs listed in **Discord Admin Role IDs**. Non-admin users cannot access `wp-admin`; they are redirected to the front end, and generated admin dashboard links are hidden from regular site navigation.

The dashboard manages:

- Discord OAuth credentials
- Members-only site access
- Bot token and guild ID
- Bot API URL and token for live bot reads when your host exposes them
- Discord bot token for outbound-only website role syncing
- Backend-only full bot sync that pushes WordPress config/profiles to the bot and pulls bot status, messages, and known profiles back
- Role groups and multi-role options
- Auto-add inherited role rules
- New member join defaults
- Point adjustments
- Advanced point rules for regular posts, forum authoring, forum replies, and weekly thresholds
- Admin point transaction audit with lifetime, redeemed, total, deductions, reasons, filters, and CSV export
- Admin chat-log review pulled from the bot, with user/channel/sort filters and CSV export
- Profile overview

## Point Rules

Point rules are edited visually. Existing rules appear first, and the **New Rule** button adds one blank rule box when needed.

Use **Server weekly post-days bonus** for weekly activity rewards like "5 posts over 3 different days." It counts regular channel posts across the server during the Sunday-Saturday week. Channel IDs and Category IDs on that rule are blacklists, so matching posts do not count.

## Website Role Toggles

Users can toggle community-selectable roles from `[jas_server_profile]`. WordPress saves the selection and tries to send it to the Discord bot API first. If the bot API is not reachable from WordPress, WordPress applies the role changes directly through Discord's API instead.

Configure these in the front-end dashboard or wp-admin:

- **Discord Guild ID**: your server ID
- **Discord Bot Token**: the bot token from the Discord Developer Portal
- **Bot API URL**: optional public WispByte URL that reaches the bot API
- **Bot API Token**: optional value matching the bot's `BOT_API_TOKEN`

The direct Discord fallback does not require WispByte to expose a port and does not poll your WordPress site. The bot must have **Manage Roles**, and the bot's highest role must be above every role it should add or remove.

If your WispByte plan exposes an HTTP port, you can also configure:

```env
BOT_API_PORT=3000
BOT_API_TOKEN=use-a-long-shared-secret
```

After changing role groups in WordPress, restart the bot or run `/roles sync-wordpress` so the bot has the latest role group definitions.

## REST Endpoints

Base path:

```text
/wp-json/jas/v1
```

Endpoints:

- `GET /profiles/{discord_user_id}`
- `POST /profiles/{discord_user_id}`
- `POST /points`
- `GET /role-groups`
- `GET /auto-rules`
- `GET /join-defaults`
- `GET /point-rules`
- `POST /bulk-actions`
