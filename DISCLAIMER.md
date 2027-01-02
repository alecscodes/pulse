# Disclaimer

**Use Pulse at your own risk.** It is shared publicly and free of charge. You decide whether it fits your needs, and you are responsible for what happens when you use it.

In this document, "the authors" means the copyright holder and everyone who has contributed to Pulse.

## Your agreement

By downloading, installing, running, changing or sharing Pulse, you confirm that:

- you have read this disclaimer and the [license](LICENSE), and you accept both;
- you have checked the code, or had someone check it for you, and decided for yourself that it is suitable and safe for your use;
- you know [what runs](#what-runs-when-you-use-pulse) on your server and agree with all of it;
- you take the risk of using it, and you will not hold the authors responsible for the result.

**If you do not agree, do not use Pulse.**

## Free to use, not for sale

Anyone may use, change and share Pulse free of charge, at home or at work. Nobody may sell it or charge money for it, and that includes paid hosting or paid support for it. The exact conditions are in the [license](LICENSE).

## Specific to this project

Pulse can miss an outage, report one that did not happen, or send an alert late or not at all. Do not make it the only monitoring for anything where downtime can cause injury, loss or damage. Monitor only the websites and systems you are allowed to monitor.

## What runs when you use Pulse

This describes the version it comes with. The code is the complete and deciding source: read it before you run it.

**Requests it sends, from your server and its IP address**

- to every website you monitor, as often as you set it, with the headers and parameters you entered, by GET or POST;
- a second visit with a real browser (Chromium, without its own sandbox) when you ask for a title or text that the first answer does not contain. It runs the scripts of that page on your server;
- a ping (`ping`) to every IP address you monitor;
- to every monitored HTTPS website once a day, to read its certificate;
- to IANA, and to the RDAP and WHOIS servers of the domain registries once a day, with the names of the monitored domains;
- to Google, Cloudflare and Apple when a check fails, to find out whether your own server is offline;
- to Telegram, if you enter a bot, with the names, addresses and errors of your monitors.

While it is being installed or updated, it also downloads software from Packagist, npm, GitHub, Docker Hub, Debian and the font service Bunny Fonts.

**What it does on your server**

- runs three processes all the time (web server, scheduler, queue), or one cron job every minute;
- changes the structure of its database when you run the migrations of a new version, and some of those changes cannot be undone;
- deletes old data every night: checks after 30 days, logs after 7 to 365 days depending on their level, and bans after 90 days;
- blocks IP addresses for 90 days after 2 failed logins or a visit to an address that only scanners look for. This can also lock out you or the people you give access to. Bots and programs such as `curl` are turned away as well.

**What it keeps**

- accounts: name, email address, hashed password and two-factor data;
- your monitors with their headers and parameters, which are not encrypted, and the history of their checks;
- logs of what happened, including the IP address and browser of visitors, and the email address used in failed logins;
- sessions, with the IP address and browser of whoever visits. One cookie keeps people logged in, and others remember choices such as dark mode.

Pulse does not send any of this to the authors, and contains no analytics or advertising.

## No warranty

Pulse is provided "as is" and "as available", without warranty of any kind, express or implied. This includes any warranty of merchantability, fitness for a particular purpose, title, non-infringement, accuracy, security, availability, or freedom from errors, data loss or harmful code. Nothing in the documentation, issues, discussions or messages from the authors creates a warranty.

## No liability

To the maximum extent permitted by applicable law, the authors are not liable for any claim, loss or damage of any kind arising from Pulse, from using it or from being unable to use it. This covers direct, indirect, incidental, special, consequential and punitive damages, including loss of data, money, profit, business or reputation, downtime, security incidents, damage to devices, fines and claims by third parties. It applies whatever the legal basis, whether contract, tort (including negligence) or anything else, and even if the authors were told that the damage was possible.

## Your responsibilities

If you install, run, change or share Pulse, you are responsible for:

- testing it and deciding whether it is suitable and safe for your purpose;
- keeping independent, tested backups;
- securing, configuring, updating and monitoring your own installation;
- following the laws and contracts that apply to you, including those on data protection, and the terms of any third-party service you connect;
- the data you process and the people you give access to.

The authors do not operate, control or have access to your installation or your data. If you run Pulse for other people, you are the provider of that service, not the authors.

## No duty to support

Pulse is developed in the authors' own time, offered free of charge and outside the course of any commercial activity. There is no obligation to provide support, answer reports, fix bugs or security problems, publish updates or keep the project available.

## Third parties

Pulse uses or connects to software, services and content made by others. Those have their own terms, and the authors are not responsible for them. Code written by others keeps its own license, even when it is part of this repository. Mentioning a product or company does not mean that it endorses this project or is connected to it. The authors are also not responsible for modified versions, forks or copies published by others.

## Limits of this disclaimer

Some laws do not allow certain warranties or liabilities to be excluded, for example liability for intentional harm or gross negligence. Nothing here excludes what cannot legally be excluded. If part of this text is invalid where you live, that part applies as far as the law allows and the rest stays in force.

This document goes together with the [license](LICENSE). If the two conflict on what you may do with the code, the license applies.
