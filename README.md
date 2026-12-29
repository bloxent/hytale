# Hytale

Everything a Hytale server needs, on one page: the server as a card, settings as forms, players and their rights, worlds with a way back, mods checked against
the exact version of the game, updates with a copy first, and planned restarts.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

This is not an official tool. It has nothing to do with Hypixel Studios, the makers of the game, nor with Modtale.

## What you get

A page "Hytale" on every server that runs the game:

- **Overview.** The server as one card: world, players and mods, address, version and memory. Below it, in sentences, what stands in the way: nobody signed
  the server in, a file with an error, a next version some mods are not made for, a start that lets everybody become administrator.
- **Signing in.** A Hytale server needs the account of its owner. One press gets the code from the server and shows it with the way to Hytale's own page. Another
  one has the server remember it, so that a restart does not ask again.
- **Settings.** Name, message, password, players, view distance, game mode, hardcore, the backups of the game and its protection against floods. Each world has
  its own form: fighting between players, falling, day and night, creatures, blocks. Earlier states can come back, and what the page does not know stays in the
  file as it is.
- **Players.** Who is on, who was here, throw out, ban with a reason, allow, only let allowed players in, name administrators, put people into the groups of the
  game or your own, and write to everybody in the chat or as a sign on their screens.
- **Worlds.** Copy one or everything, download, upload, take a world out of a backup of the game, duplicate, rename, choose where people arrive, begin a new one
  with a seed, delete with a way back.
- **Mods.** What each mod says about the versions it is made for, held against yours and against the next one. Search Modtale and install with everything a mod
  needs, or upload your own file. Switch, update, delete with a way back, and the settings of mods as a form.
- **Version.** What runs here, what is newest, and which of your mods will not go along. Update with a copy of everything first, or hold a version where the egg
  can do that.
- **Restarts.** At fixed times, with a warning to the players, a copy before, once nobody is on, and left out when a new version would break a mod. A restart
  people were told about can still be called off.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

The servers, people and mods in the pictures are made up, except the one from Modtale. They were taken with a stand-in for the game, not with the game itself.

### See how the server is doing

World, players, mods and version on one card. Below, in sentences, what stands in the way, with a button that leads there.

![Overview with the card of the server and what stands in its way](art/page.webp)

### Sign the server in

One press gets the code from the server. You type it at Hytale's own page; this page never sees your password. The code in the picture is made up.

![The code for signing in, with the way to the page of Hytale](art/signin.webp)

### Change the settings

Name, password, players, view distance, game mode, backups and protection, with limits and plain explanations. The password is never shown.

![Settings of the server as a form](art/settings.webp)

### Give each world its own rules

Fighting between players, falling, day and night, creatures and blocks, for one world at a time.

![Settings of a single world](art/world.webp)

### Look after the players

Who is on, with name, ID and rights. One press makes somebody an administrator, bans or throws out. Below, the lists of the game.

![Players online with their actions](art/players.webp)

### Ban with a reason

The player reads the reason. It can stay empty.

![Dialog for a ban with its reason](art/ban.webp)

### Keep worlds safe

Every world with its size, its last save and its seed, and below the copies. What you replace or delete becomes a copy too.

![Worlds with their actions, and the copies below](art/worlds.webp)

### Bring a copy back

Everything or one world. The page says what is replaced before it does anything.

![Dialog that brings a copy back](art/back.webp)

### Begin a new world

With a seed of your own, or with one the game picks. You decide whether players arrive there.

![Dialog for a new world with name, seed and game mode](art/fresh.webp)

### See which mods fit

Each mod with the versions it was made for, held against yours and against the next one. Switch it, update it, delete it with a way back.

![Mods with a word on whether they fit](art/mods.webp)

### Install from Modtale

You see what comes along with a mod before anything is fetched.

![Dialog that lists everything a mod brings](art/modtale.webp)

### Know what an update breaks

What runs here, what is newest, and which mods will not go along.

![The version of the game and what each mod says to the next one](art/version.webp)

### Update with a copy first

Worlds, players, lists and settings are copied before the new version is fetched.

![Dialog before an update](art/update.webp)

### Plan restarts

Times and days, waiting until nobody is on, a warning in the chat, and a copy before.

![Planned restarts with their options](art/plan.webp)

### On the phone, from right to left

All pages work on a small screen. Seven languages, Arabic among them.

![The overview in Arabic on a phone](art/phone.webp)

## Install

In the panel: take the `.pteroext` file from the newest release, open Admin, Extensions, press Install, choose it and tick "Enable after install".

Or with [blx](https://github.com/bloxent/bloxent):

    blx install hytale

You need Pterodactyl v2. The queue and the scheduler of the panel have to run, as the panel itself needs them.

It finds servers of Hytale by their egg: the ones of Pterodactyl and Pelican both fit, and any other that starts `HytaleServer.jar`. No egg of our own is needed. If
yours is not found, write its name under Admin, Extensions, Hytale.

## Use

Open a server and there "Hytale". Administrators and the owner of a server may do everything. Others get rights one by one, on the page of the users of a
server:

| Right | What it allows |
|---|---|
| `ext.hytale.view` | the page, overview and version |
| `ext.hytale.settings` | the settings of the server |
| `ext.hytale.players` | players with their IDs, allow, ban, throw out, write to everybody |
| `ext.hytale.admins` | name administrators and give groups |
| `ext.hytale.worlds` | everything about worlds, also their settings |
| `ext.hytale.mods` | everything about mods |
| `ext.hytale.restart` | restart, plan, update, hold. An update copies all worlds first, also for somebody without `ext.hytale.worlds` |
| `ext.hytale.signin` | see the code with which the server signs in |

The panel's own rights count too: whoever may not read files, write files, use the console or stop the server there cannot do it here either.

The game keeps its worlds, lists and settings in memory while it runs and writes them when it stops. So most changes need the server to be off. The page says so, asks,
stops the server the way the egg does, changes the files and starts it again. It never kills the game: after ten minutes without an end it gives up and
changes nothing. Bans, rights and messages go through the console of the game while it runs, and nobody has to leave.

Under Admin, Extensions, Hytale: which eggs count, whether the panel may ask Hytale for new versions, and how many copies made before restarts stay.

## Its folder on the server

Everything the page puts aside lies in `.hytale-bloxent` in the root of the server:

| Folder | What is in it |
|---|---|
| `worlds` | copies, and worlds that were deleted or replaced |
| `before` | earlier states of settings files |
| `mods-off` | mods that are switched off |
| `mods-gone` | mods that were deleted or replaced |
| `mods` | what Modtale said about a mod when it was installed |
| `arrivals` | uploads that are not in place yet |
| `unpacked` | an archive while it is being opened, empty afterwards |

They count towards the disk of the server.

## With our other extensions

It works alone. If one of these is there, it uses it:

| Extension | What it adds |
|---|---|
| Plans | for which servers it is open, how many copies by hand, whether mods may be changed |
| Planner | planned restarts in the calendar |
| Hooks | updated, restarted, a restart left out, a restart that failed |
| Bloxent itself | what is at work right now, under Admin, Bloxent, Health |
| Zrzur Bot | a message in Zrzur when a planned restart failed or was left out |

While another extension works on the same server this one waits, and the others wait for it.

## What is safe about it

- Every address checks its right on the server, not only on the page.
- Settings are written one by one into the file as it is. A file with an error is never written over.
- What is sent to the console is one line made here out of checked parts. A name with a quote, a dash in front or a line break is refused.
- Archives are looked through before the node opens them: nothing may point out of its folder, no links, no more than the disk takes.
- Whatever changes places waits ready beside first. If something breaks off, everything goes back to where it was, also after the panel was away.
- The password of the server is never shown. The files that hold its sign-in are never read and never in a copy.
- The code to sign in is shown only to those with that right, and only if the game itself printed it with an address of hytale.com.

## Limits

**Nothing here was tried with the real game.** That needs an account that owns Hytale, and we have none. It ran against the panel's own code with a pretended node
and a pretended game, which we made after what others have written down. So these were read, not tried:

- **Lines of the log:** that the game is up, who comes and goes, the code to sign in, whether the server is signed in, whether a backup worked. If one reads differently, the
  page misses it: a player is not listed, or no code appears.
- **Commands:** `/auth login device`, `/auth persistence Encrypted`, `/whitelist`, `/ban`, `/unban`, `/perm user`, `/kick`, `/say`, `/notify`, `/backup`, and `/stop` from the egg. If one has
  changed, the game does nothing. For allowed players, bans and rights the page looks into the game's files and says "sent" instead of "done". The others show in the log, or not at all.
- **`permissions.json` and `bans.json`:** their layout, and that the game takes over what was written while it was off.
- **`config.json` of the server and of the worlds:** the names of the settings, and that the game keeps what was written.
- **Worlds:** that the game opens a world that was copied, brought back, renamed or begun with a seed here.
- **Mods:** that the game loads what was installed here, and that a mod said to fit really starts.
- **Updates:** a real update by the egg, from one version to the next.

So make a copy first, look twice the first time, and tell us what is off.

- Hytale is in early access. Names of settings, lines of the log and commands are those of version 0.8 and may change with an update. The page then says "not known" or
  leaves a setting out; it does not guess.
- Hytale's own manual could not be read by our tools, only what search engines quote of it. The rest comes from the public eggs and images, guides and programs of
  others (see "Sources").
- Worlds of a newer version do not open in an older one. The way back from an update is the copy, together with the older version, and the egg of Pterodactyl always
  brings the newest. So there a version cannot be held, and the page says so.
- What a mod says about versions is written by its maker, and many say nothing. "Fits" means that it says so, not that somebody tried it.
- Whether a needed mod is missing is read from the mod itself. Some makers name it only at Modtale: then it comes along when you install, but nothing warns you when you
  switch it off later.
- Mods come from Modtale or from a file of yours. CurseForge lets nobody ask without a key of its own, so it is not here.
- Before version 0.7 the list of allowed players was another file. The game moves it at its next start; until then the page shows that list closed.
- Throwing somebody out goes by name. If the name of another person who is on begins the same way, the page refuses, because the game could take the wrong one.
- A backup the game makes itself holds worlds and players, not settings and lists.
- The page does not change the port or the mode in which the server checks who joins. It warns when that check is off.
- The line "Bloxent by Zrzur" has to stay. Where it is removed, the extension stops until it is back; the panel and the server go on.

## Outside calls

| Where | When | What is sent |
|---|---|---|
| `maven.hytale.com` | the overview or the version is opened, once an hour at most; can be switched off | nothing but the question |
| `api.modtale.net` | somebody searches, installs or looks for new versions of mods | the words of the search, the number of a mod |
| `cdn.modtale.net` | a mod is installed; the node fetches it | the address of the file |

No tracking.

## Remove it

    blx remove hytale

Or on the page Extensions. Its tables in the panel go. The server stays as it is and runs on. The folder `.hytale-bloxent` stays too, because worlds and mods
somebody may still want lie in it: delete it in the file manager when nobody needs them. Mods that were switched off lie there as well.

## Development

    npm install
    npm run build        # the page
    npm run types
    npm run words        # seven languages: the same keys, the same places in the text
    bash tests/alone.sh  # Docker, no panel needed: units, every address, removal
    bash tests/alone.sh near
    npx vitest run --config tests/vitest.config.mjs
    bash tests/run.sh <panel> <server>   # also with a real panel, a real node and the pretended game

`tests/tools.php` holds the pretended node. It keeps real files in a folder, so moving, packing and going back are really done.

## Sources

Looked up on 28 December 2026.

| What | Where |
|---|---|
| Versions | `https://maven.hytale.com/release/com/hypixel/hytale/Server/maven-metadata.xml`, <https://hytale.com/news/2026/12/hotfixes-update-8> |
| Start options, folders, stop command | the eggs in <https://github.com/pterodactyl/game-eggs> and <https://github.com/pelican-eggs/games-standalone>, the images in <https://github.com/pterodactyl/yolks> |
| Settings, worlds, backups, manifest of mods | <https://hytale-docs.pages.dev> |
| Rights, bans, signing in, lines of the log | <https://github.com/Hybrowse/hytale-server-docker>, <https://github.com/KyuubiDDragon/KyuubiSoft-Hytale-Panel>, <https://github.com/Stormster/hytale-server-manager> |
| Manual | <https://support.hytale.com/hc/en-us/articles/45326769420827>, only as quoted by search engines |
| Mods | `https://api.modtale.net/api/v1` |

## License

[PolyForm Perimeter 1.0.0](LICENSE). The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is
back. The panel, its servers and its files are not touched, and nothing is sent to us.
