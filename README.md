# Wordle Scorekeeper

Track your Discord group's daily Wordle results on one pinned scoreboard. Each official recap triggers a silent replacement. Discord may announce the pin separately. Your Windows computer can stay off once your PHP host takes over.

[Windows setup](#windows-setup) · [Manual setup](#manual-setup) · [Commands](#commands) · [Upgrades](#upgrades)

## See it in action

These are real bot renders from fictional players and generated results. Select any image to enlarge it.

| Pinned dashboard | Private statistics |
| :---: | :---: |
| [![Mira leads Jasper by 14 wins after 73 sample games](docs/dashboard.png)](docs/dashboard.png) | [![Guess distribution for two fictional players](docs/guesses.png)](docs/guesses.png) |

<details>
<summary>See the numbered calendar for three months</summary>

<img src="docs/calendar.png" width="460" alt="Fictional results from April through June, with a numbered tile for each day">

</details>

## Automatic dashboard cleanup

After a restore, an older scoreboard can remain pinned even if the bot has lost its message ID. Scorekeeper checks the channel’s pins and 100 most recent messages after pinning a new dashboard and every six hours thereafter.

It verifies that the current dashboard is pinned before removing older live dashboards posted by this bot. If it finds a newer dashboard, cleanup stops. It leaves `/wordlescore` copies, announcements, player messages and other bots’ posts alone.

If the board looks stale, run `/wordlehealth` privately. Compare **Latest puzzle** with the pinned board and check **Last successful check** before attempting to reimport scores.

## Windows setup

You need permission to add a bot to your Discord server, an English **daily results recap with at least two players**, and a web host with HTTPS, private file storage and a once-per-minute scheduled task. Use PHP 8.1+ (64-bit) with cURL, Sodium, JSON, ctype and zlib for both web and command-line PHP. Windows only prepares files. No local PHP or Node.js installation is needed.

### 1. Create your Discord bot

1. Open the [Discord Developer Portal](https://discord.com/developers/applications), select **New Application** and choose a name. Create a separate scorekeeper app. The official Wordle app stays in the channel.
2. Under **Bot**, enable **Message Content Intent** and save. Use **Reset Token** on this new bot to get its token. Keep it private.
3. Under **Installation**, choose **Guild Install** with the `bot` and `applications.commands` scopes. Grant **View Channel**, **Read Message History**, **Send Messages**, **Embed Links**, **Attach Files** and **Pin Messages**. Use the install link to add the bot to your server. Check that the Wordle channel allows those permissions.

### 2. Run the wizard

1. [Download the project](https://github.com/crashinz/Wordle-Scorekeeper/archive/refs/heads/main.zip), choose **Extract All**, then double-click **setup.cmd** in the extracted folder.
2. Right-click the official results message in Discord and choose **Copy Message Link**. Paste it into the window. Choose the **most recent official results recap showing at least two players**. The bot automatically finds earlier games and catches up with newer ones.
3. Enter the puzzle number printed on that recap's image, then paste your new bot token. Hidden input is normal. Press Enter.

![Illustrated example showing a recap link and puzzle number 1454, separate from a 73-day streak](docs/recap.svg)

The wizard reads three IDs from the link, looks up the [application ID and public key directly with Discord](https://docs.discord.com/developers/resources/application#get-current-application), and saves `config.php` and `seed.json` inside **wordlebot**. If lookup is unavailable, copy the two app fields from **General Information**. The host discovers players from the recap. Posting stays off until step 5.

### 3. Upload the files

![Private PHP files and public endpoint in separate folders](docs/upload.svg)

Open the folder **containing** your website's public directory. Its name may be `public_html`, `www` or `htdocs`. Keep these two destinations separate.

| Destination on host | Files from your download |
|---|---|
| Private `wordlebot/` beside the public directory | `config.php`, `seed.json`, `core.php`, `cron.php`, `multiplayer.php`, `reports.php`, `scorecard.php` |
| Public `public_html/wordlebot/` | Only `index.php` from `public_html/wordlebot/` |

**Never put your config, seed, backups or state in the public directory.** If your host uses a different layout, adjust `$dir` near the top of the public index.php to point to the private folder. Leave setup scripts and docs on your computer.

### 4. Connect Discord and test the schedule

1. Under **General Information** in the Developer Portal, set **Interactions Endpoint URL** to `https://YOUR-DOMAIN/wordlebot/index.php` with your own domain. Save it. A normal browser visit returns HTTP 405 by design.
2. In your host's scheduler, select PHP and the **private** `wordlebot/cron.php`. Choose **Every minute**. If the host asks for a cron expression, use `* * * * *`. If it asks for a shell command, replace both sample paths in `/usr/bin/php /home/ACCOUNT/wordlebot/cron.php` with your host's paths. Include any path prefix supplied by the host only once.
3. Wait for **Setup only. No Discord changes.** in the job output. While you see **Importing history**, leave the job running. It reads up to 100 channel messages each minute and saves its progress automatically. Check the puzzle range, game count and any missing games before continuing. If the check fails, keep setup mode on and see [Troubleshooting](#troubleshooting).

**How far back does it go?** The bot imports readable official recaps from the current group streak, including solo results and draws. It skips chat and stops at day one, a detected streak change, an unrecognized recap or the oldest available message. Deleted results cannot be recovered from chat. Past wins count without replaying announcements. Existing installations keep their saved history.

### 5. Turn on posting

Run **setup.cmd** again from the same folder. Type **LIVE** when ready. Upload only the updated private `config.php`. Keep the existing `state.json`. The bot registers commands gradually, so allow several minutes. Try **/wordlescorep** for a private preview and **/wordlehealth** to check the schedule. Run only one scheduled job per channel.

## Manual setup

On macOS, Linux or Windows you can skip the wizard. Complete step 1, extract the project, then create these two files in the private `wordlebot` directory.

- Copy `config.example.php` to `config.php`. Fill in the app ID, public key, token, server and channel. Keep `'live'=>false` and use `'names'=>[]` for automatic names.
- Create `seed.json` using the puzzle number and message ID from your recap. Use the latest recap with two or more players. The last three parts of a Discord message link are the server, channel and message IDs in that order. Keep the ID in quotes.

```json
{"start":{"number":1454,"source":"123456789012345678"}}
```

To skip automatic history, add `"history":false` inside `start` before the first run. Follow steps 3 and 4. For step 5, change `'live'=>false` to `'live'=>true` in your private config and upload it again.

## Troubleshooting

| Symptom | What to check |
|---|---|
| Discord cannot verify the endpoint | Confirm HTTPS, the public index.php path, private folder access, PHP Sodium and the matching app public key. |
| Could not open input file | Check the scheduler path to the private cron.php and look for a duplicated home directory prefix. |
| Recap unavailable | Confirm Message Content Intent, channel access, Read Message History and the link to an official daily recap. |
| Commands missing | Check for **Live** in the job output and allow time for command registration. |
| Board appears without a pin | Allow Pin Messages in that channel. The job retries automatically. |

## Multiplayer

Two players keep the original image dashboard. A third player in an official recap automatically switches the board to ranked standings. Past scores remain in their original player slots. A player who joined later has no attempts recorded before joining. The bot tracks wins, current and best winning streaks, solve averages and guess distributions. Tied win totals share a rank. Only the first ten players appear on the public board. Use the page buttons privately to see everyone.

P1, P2 and so on are permanent player numbers, independent of rank. For example, use /wordlerivalry first:1 second:3 to compare P1 with P3. The Rivalry button compares the two highest ranked players. In groups, this comparison recalculates results using only the selected pair on days both played. The group calendar uses green for any outright win. Use /wordlehistory to see who won.

Discord mentions identify players by ID. Plain @names are matched against known aliases or tracked by name until a matching mention is available. Identical display names or name changes without a mention can be ambiguous. Use distinct names. Additional display labels can be set in the private config names array in player number order.

The lowest successful score wins. Solo solves count. A tie for the lowest successful score counts as one draw. A tie below first place does not affect the winner. If nobody solves, nobody wins. The dashboard counts wins, draws and unsolved games separately. Missing games interrupt win streaks.

## Commands

- /wordlescore posts a silent public copy. It stays separate from the pinned dashboard.
- /wordlescorep shows the same standings privately.
- Statistics, This Month, Records, Calendar and Rivalry buttons reply privately on the dashboard and copies.
- /wordlestats privately shows solve averages, guess distributions, misses and longest winning streaks.
- /wordlemonth and /wordleyear privately show the current period by Eastern puzzle date.
- /wordlehelp explains the commands and scoring privately.
- /wordlehistory accepts an optional puzzle number. Previous, Next and Latest navigate saved results. The source link opens the original Discord post.
- /wordlecalendar accepts an optional year. The private calendar has four quarter buttons. Gold and green indicate player wins, gray a draw, red an unsolved game, purple a missing number and charcoal a date outside the recorded span.
- /wordlerivalry shows shared-game results, largest overall leads and largest deficits recovered to take a lead.
- /wordlehealth shows the last successful check, stored pin status, most recent backup, puzzle gaps and pending alerts.

## Upgrades

**Adding automatic cleanup to the previous multiplayer release?** Replace only the private [wordlebot/cron.php](wordlebot/cron.php). Keep your live configuration, state, seed, backups and schedule.

Already running the multiplayer version? The Windows wizard is for new installations. Keep your configuration, seed and state. For the latest calendar rendering, replace private scorecard.php. For automatic names, update private cron.php and public index.php together and use an empty names array only if the state already contains player labels.

### Upgrading from the two-player recap dashboard

Upload private multiplayer.php first, then reports.php, core.php and cron.php. Keep your live state.json, configuration, backups and seed. No public endpoint change or new permission is required. The next minute job updates the comparison command. The original two-player view stays active until a third player appears.

## Upgrading an existing dashboard

Keep the live state.json, configuration, seed, backups and cron schedule. First upload wordlebot/multiplayer.php, wordlebot/reports.php and wordlebot/scorecard.php to the private directory. Next upload public_html/wordlebot/index.php, then the private core.php and cron.php together. Allow about four minute jobs for new commands to register. The current dashboard is updated in place. The optional scorekeeper.png is an avatar for the Discord developer portal. It does not need to go on the web host.

## Alerts and records

The bot announces an overall tie, a new overall leader after a different player led, a new personal winning streak of at least two, or newly detected gaps between known puzzle numbers. An overall tie preserves the previous leader for detecting a later takeover. A comeback measures the largest deficit a player has overcome to lead outright. Head-to-head results exclude solo games. Solo solves still count in all-time leads, comebacks and monthly standings. The initial history establishes records without replaying celebrations.

The monthly report starts with the month of installation. It goes out at or after 2 PM Eastern on the first of the next month, once a recap covers the final puzzle or a later puzzle. It lists the top 20 players by wins, draws, unsolved games and any dates missing from the month. All automatic announcements suppress notifications and mentions. Discord may still announce pins.

## Upgrade from daily posts

Grant Attach Files and Pin Messages in the Wordle channel. Upload private wordlebot/multiplayer.php, wordlebot/reports.php and wordlebot/scorecard.php first, public_html/wordlebot/index.php next, then private core.php and cron.php together. Keep all existing config, seed, backups and state. The private /wordlescore becomes /wordlescorep and the public /wordleboard becomes /wordlescore over two minute jobs with a third run to verify the new public command. The first run creates the dashboard. Earlier daily posts and on-demand copies stay in the channel. Only older live dashboards qualify for [automatic cleanup](#automatic-dashboard-cleanup).

When the latest recorded recap is newer than the dashboard, the next check replaces the board once, even after downtime. If pinning is denied, the bot keeps the previous dashboard and retries the pin every five minutes. The generated image uses built-in text masks. build-card.py is only for maintainers regenerating them with Pillow and Windows fonts. Unsupported names fall back to a text embed.

## Operation and recovery

Already have a custom historical import? See the [legacy seed reference](docs/legacy.md). New installations import history automatically.

The service reads only the configured channel and accepts English recap text from the pinned official bot ID with Discord user mentions or configured display names. It ignores playing notifications and chat. It derives puzzle numbers from the verified streak offset, without reading images automatically. A skipped recap leaves a gap. Check the images before manually entering any missing score. If the group streak resets, stop the job, back up state.json and verify the first new recap's image number. Set offset in state.json to that number minus the new group streak day and lastDay to zero, preserving games and cursor. Resume the job. Conflicting results need manual review. Edits to older recaps are not automatically rescored.

Private state and the last 30 daily snapshots stay outside the web root. Store a separate private copy. Review cron output on failures. Discord delivery uses a persistent queue, recent-message checks and nonces to reduce duplicates. Run php test.php locally for offline tests. No Discord credentials are required for tests.