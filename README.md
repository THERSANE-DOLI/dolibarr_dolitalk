# DOLITALK FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

Messaging between the users of Dolibarr, as simple as a phone messaging app: a thread on each card, then direct
messages and groups (next lots). Full documentation: setup page, tab Documentation (`doc/`).

## Contract shared with a future core module

Written to the rules of the core so that it can become the core module `talk` by a mechanical rename. Until then
both can be installed together: distinct identity (folder `dolitalk`, classes `DoliTalk*`, constant
`MAIN_MODULE_DOLITALK`, rights `dolitalk`), shared contract (tables `llx_talk_*`, settings `TALK_*`, JS tool
`Dolibarr.tools.talk` and context vars `talk.*`, events `talk` of the real time service). When the core module is
enabled, the activation of this one is refused.

## Tests

```shell
cd test/phpunit
DOLI_TEST_DB=dolibarr_v24 phpunit -c phpunit.xml    # test databases only
```

## Licenses

GPLv3 or (at your option) any later version. See file COPYING for more information.
