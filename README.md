# Wordle Scorekeeper

Independent multiplayer Discord companion for a PHP host. A minute job checks the official Wordle app's daily recaps in one channel. After each official recap the bot posts a silent replacement, pins it, then deletes its previous dashboard. Discord can announce the pin separately. An unread badge can still appear.

The lowest successful score wins. Solo solves count. A tie for the lowest successful score counts as one draw. A tie below first place does not affect the winner. If nobody solves, nobody wins. The dashboard counts wins, draws and unsolved games separately. Missing games interrupt win streaks.

## Multiplayer

Two players keep the original image dashboard. A third player in an official recap automatically switches the board to ranked standings. Past scores remain in their original player slots. A player who joined later has no attempts recorded before joining. The bot tracks wins, current and best winning streaks, solve averages and guess distributions. Tied win totals share a rank. Only the first ten players appear on the public board. Use the page buttons privately to see everyone.

P1, P2 and so on are permanent player numbers, independent of rank. For example, use /wordlerivalry first:1 second:3 to compare P1 with P3. The Rivalry button compares the two highest ranked players. In groups, this comparison recalculates results using only the selected pair on days both played. The group calendar uses green for any outright win. Use /wordlehistory to see who won.

Discord mentions identify players by ID. Plain @names are matched against known aliases or tracked by name until a matching mention is available. Identical display names or name changes without a mention can be ambiguous. Use distinct names. Additional display labels can be set in the private config names array in player number order.

## Installation

1. Use PHP 8.1+ (64-bit) with cURL, Sodium, JSON, zlib and HTTPS. Create a new Discord application at https://discord.com/developers/applications and enable Message Content Intent under Bot. Use Guild Install with bot and applications.commands. Invite to your server. Allow View Channel, Read Message History, Send Messages, Embed Links, Attach Files and Pin Messages in your Wordle channel. No Administrator permission is necessary. Keep the token private.
2. Make a private wordlebot directory beside public_html. Copy multiplayer.php, core.php, reports.php, scorecard.php and cron.php into it. Create a private seed.json there. For a new group, use an official recap with at least two players. Replace the number below with the puzzle number on its image and the source with its Discord message ID (enable Developer Mode and use Copy Message ID). Enter the first two names in recap order during setup. Additional players are detected automatically.

       {"start":{"number":2000,"source":"123456789012345678"}}

   For an existing two-player historical import, use the following alternative format. If given an existing private seed, use it unchanged. Otherwise enable Developer Mode in Discord, copy the recap message ID, and use the puzzle number printed on its image. For example, if puzzle 2000 is group streak day 90, offset is 2000 minus 90. Player order must match the two scores in your configuration. The anchor must show two different scores and both real Discord mentions. Use puzzle numbers for anchors. For plain-text names add an optional "aliases" field to seed.json with two lists in player order, for example [["One"],["Two"]]. Replace the example ID below.

       {"offset":1910,"anchors":[2000],"games":{"2000":{"scores":["3","4"],"source":"123456789012345678"}}}

   Use strings 1 to 6, X for a miss and - for absent. A real historical import can contain many games. The final source must be an official recap. The bot verifies the anchors against Discord and identifies both players by ID. It will not publish seed games.
3. Copy setup.cmd and setup.ps1 beside your local seed.json and run setup.cmd on Windows, or copy config.example.php to config.php and fill in the fields. Use the new app's Application ID, Public Key and bot token. The optional local channel.json contains server and channel IDs and the two player names. Never publish private files. Only upload config.php, seed.json, multiplayer.php, core.php, reports.php, scorecard.php and cron.php to the private directory.
4. Put public_html/wordlebot/index.php at that same relative location on the host. If your host uses a different layout, adjust the private directory path at the top of index.php. Set the Discord application's Interactions Endpoint URL to https://YOUR-DOMAIN/wordlebot/index.php in General Information. A normal browser visit returns 405 by design.
5. Run the private cron.php with PHP CLI once per minute. In setup mode it checks identity, verifies historical messages and prints totals. It makes no Discord changes. Check those totals before switching 'live'=>false to 'live'=>true in private config.php. Re-upload only config.php. The next run registers the ten guild commands and catches up on new recaps. Command registration runs in stages, one write per minute. Keep the existing state.json on subsequent deployments. Never run a second instance against the same channel.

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

## Upgrading from the two-player recap dashboard

Upload private multiplayer.php first, then reports.php, core.php and cron.php. Keep your live state.json, configuration, backups and seed. No public endpoint change or new permission is required. The next minute job updates the comparison command. The original two-player view stays active until a third player appears.

## Upgrading an existing dashboard

Keep the live state.json, configuration, seed, backups and cron schedule. First upload wordlebot/multiplayer.php, wordlebot/reports.php and wordlebot/scorecard.php to the private directory. Next upload public_html/wordlebot/index.php, then the private core.php and cron.php together. Allow about four minute jobs for new commands to register. The current dashboard is updated in place. The optional scorekeeper.png is an avatar for the Discord developer portal. It does not need to go on the web host.

## Alerts and records

The bot announces an overall tie, a new overall leader after a different player led, a new personal winning streak of at least two, or newly detected gaps between known puzzle numbers. An overall tie preserves the previous leader for detecting a later takeover. A comeback measures the largest deficit a player has overcome to lead outright. Head-to-head results exclude solo games. Solo solves still count in all-time leads, comebacks and monthly standings. The initial history establishes records without replaying celebrations.

The monthly report starts with the month of installation. It goes out at or after 2 PM Eastern on the first of the next month, once a recap covers the final puzzle or a later puzzle. It lists the top 20 players by wins, draws, unsolved games and any dates missing from the month. All automatic announcements suppress notifications and mentions. Discord may still announce pins.

## Upgrade from daily posts

Grant Attach Files and Pin Messages in the Wordle channel. Upload private wordlebot/multiplayer.php, wordlebot/reports.php and wordlebot/scorecard.php first, public_html/wordlebot/index.php next, then private core.php and cron.php together. Keep all existing config, seed, backups and state. The private /wordlescore becomes /wordlescorep and the public /wordleboard becomes /wordlescore over two minute jobs with a third run to verify the new public command. The first run creates the dashboard. No earlier posts or on-demand copies are deleted.

When the latest recorded recap is newer than the dashboard, the next check replaces the board once, even after downtime. If pinning is denied, the bot keeps the previous dashboard and retries the pin every five minutes. The generated image uses built-in text masks. build-card.py is only for maintainers regenerating them with Pillow and Windows fonts. Unsupported names fall back to a text embed.

## Operation and recovery

The service reads only the configured channel and accepts English recap text from the pinned official bot ID with Discord user mentions or configured display names. It ignores playing notifications and chat. It derives puzzle numbers from the verified streak offset, without reading images automatically. A skipped recap leaves a gap. Check the images before manually entering any missing score. If the group streak resets, stop the job, back up state.json and verify the first new recap's image number. Set offset in state.json to that number minus the new group streak day and lastDay to zero, preserving games and cursor. Resume the job. Unexpected players or conflicting results need manual review. Edits to older recaps are not automatically rescored.

Private state and the last 30 daily snapshots stay outside the web root. Store a separate private copy. Review cron output on failures. Discord delivery uses a persistent queue, recent-message checks and nonces to reduce duplicates. Run php test.php locally for offline tests. No Discord credentials are required for tests.