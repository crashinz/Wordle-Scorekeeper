# Wordle Scorekeeper

Independent two-player Discord companion for a PHP host. A minute job checks the official Wordle app's daily recaps in one channel. A fresh scoreboard follows each new recap with push and desktop notifications suppressed and mentions disabled. An unread badge can still appear.

The lowest successful score wins. Solo solves count. Equal successful scores draw. Two failures or one solo failure earn no wins. The dashboard counts wins, draws and unsolved games separately. Missing games interrupt win streaks.

## Installation

1. Use PHP 8.1+ (64-bit) with cURL, Sodium, JSON and HTTPS. Create a new Discord application at https://discord.com/developers/applications and enable Message Content Intent under Bot. Use Guild Install with bot and applications.commands. Invite to your server. Allow View Channel, Read Message History, Send Messages and Embed Links in your Wordle channel. No Administrator permission is necessary. Keep the token private.
2. Make a private wordlebot directory beside public_html. Copy core.php and cron.php into it. Create a private seed.json there with an official two-player recap as your starting point. If given an existing private seed, use it unchanged. Otherwise enable Developer Mode in Discord, copy the recap message ID, and use the puzzle number printed on its image. For example, if puzzle 2000 is group streak day 90, offset is 2000 minus 90. Player order must match the two scores in your configuration. The anchor must show two different scores and both real Discord mentions. Use puzzle numbers for anchors. For plain-text names add an optional "aliases" field to seed.json with two lists in player order, for example [["One"],["Two"]]. Replace the example ID below.

       {"offset":1910,"anchors":[2000],"games":{"2000":{"scores":["3","4"],"source":"123456789012345678"}}}

   Use strings 1 to 6, X for a miss and - for absent. A real historical import can contain many games. The final source must be an official recap. The bot verifies the anchors against Discord and identifies both players by ID. It will not publish seed games.
3. Copy setup.cmd and setup.ps1 beside your local seed.json and run setup.cmd on Windows, or copy config.example.php to config.php and fill in the fields. Use the new app's Application ID, Public Key and bot token. The optional local channel.json contains server and channel IDs and the two player names. Never publish private files. Only upload config.php, seed.json, core.php and cron.php to the private directory.
4. Put public_html/wordlebot/index.php at that same relative location on the host. If your host uses a different layout, adjust the private directory path at the top of index.php. Set the Discord application's Interactions Endpoint URL to https://YOUR-DOMAIN/wordlebot/index.php in General Information. A normal browser visit returns 405 by design.
5. Run the private cron.php with PHP CLI once per minute. In setup mode it checks identity, verifies historical messages and prints totals. It makes no Discord changes. Check those totals before switching 'live'=>false to 'live'=>true in private config.php. Re-upload only config.php. The next run registers the six guild commands and catches up on new recaps. Newer recaps after the seed may each produce one silent scoreboard. Keep the existing state.json on subsequent deployments. Never run a second instance against the same channel.

## Commands

- /wordlescore shows the current standings privately.
- /wordleboard shares the standings silently in the channel.
- /wordlestats privately shows solve averages, guess distributions, misses and longest winning streaks.
- /wordlemonth and /wordleyear privately show the current period by Eastern puzzle date.
- /wordlehelp explains the commands and scoring privately.

## Operation and recovery

The service reads only the configured channel and accepts English recap text from the pinned official bot ID with Discord user mentions or configured display names. It ignores playing notifications and chat. It derives puzzle numbers from the verified streak offset, without reading images automatically. A skipped recap leaves a gap. Check the images before manually entering any missing score. If the group streak resets, stop the job, back up state.json and verify the first new recap's image number. Set offset in state.json to that number minus the new group streak day and lastDay to zero, preserving games and cursor. Resume the job. Unexpected players or conflicting results need manual review. Edits to older recaps are not automatically rescored.

Private state and the last 30 daily snapshots stay outside the web root. Store a separate private copy. Review cron output on failures. Discord delivery uses a persistent queue, recent-message checks and nonces to reduce duplicates. Run php test.php locally for offline tests. No Discord credentials are required for tests.