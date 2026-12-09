# Backlog

Wat bekend is en nog niet gedaan. Eén sectie per item, in de vorm **Risk**, **Why now**,
**Fix**. Geen ideetjes en geen wensen: staat het hier, dan is het een risico met een reden
dat het nu telt. Iets wat hier af is, gaat eruit - een backlog die groeit en nooit krimpt
is een lijst die niemand meer leest.

## Staging en productie delen één host

**Risk.** `vakproef1` (productie, `vakproef.nl`) en `vakproef2` (staging,
`staging.vakproef.nl`) draaien op dezelfde machine: één host, één schijf, één Postfix, één
docker-daemon. Het geheugen is per container begrensd (op de host afgesproken, niet in
`deploy/docker-compose.prod.yml`), de schijf is dat niet. Een staging-deploy die veel
schrijft - een image die wordt gepulld, een migratie over een grote tabel, een image die
blijft staan, een log dat volloopt - kan daarmee productie laten omvallen: dezelfde schijf,
dezelfde Postfix, dezelfde daemon. En de promotievolgorde maakt het scherper, niet beter:
elke merge landt eerst op de machine waar de klant ook op zit.

**Why now.** Dit moet geregeld zijn vóór er een derde klant bij komt. Met zijn tweeën is het
één gedeelde pech; met zijn drieën is het een storing die de verkeerde klant treft, en dan is
de vraag niet meer "welke stage deployt er" maar "wiens data stond op die schijf". Een tweede
host is bovendien een inrichting die je doet als er niets stuk is.

**Fix.** Eén host per stage: staging gaat naar een eigen machine (`staging.vakproef.nl` met
zijn eigen IP en certificaat), productie blijft waar het staat. Dat vraagt een derde GitHub
Environment-variant (of een tweede environment-paar), `DEPLOY_HOST`/`DEPLOY_PATH` per stage in
plaats van per instance, en dezelfde Postfix-inrichting op de nieuwe host (PTR, OpenDKIM, SPF
- zie `docs/runbook.md`, "Mail"). Tot die tijd: de schijf op vps1 in de gaten houden
(`df -h`), en een staging-deploy niet laten samenvallen met een productie-deploy - dat laatste
is geen oplossing, het is uitstel.
