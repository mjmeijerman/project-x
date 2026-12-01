# Runbook

Operationele procedures voor Credentia. Deze pagina wordt gevuld zodra de
productie-omgeving bestaat (PR 7); de koppen staan er nu al zodat niets vergeten
wordt.

## Omgeving

- Host: `vps1.markmeijerman.nl`
- Container publiceert op `127.0.0.1:8095`, nginx op de host proxyt met TLS
- MariaDB draait op de host, bereikbaar vanaf de container via `172.17.0.1`
- Redis in de stack, Horizon voor queue-beheer
- nginx serveert in productie nog geen statische assets (`public/build`): die
  container heeft de broncode niet in huis. In PR 7 komt daar een volume dat app
  en nginx delen.

## Deploy

_TODO (PR 7): commando, volgorde, healthcheck, wat te doen bij een falende stap._

## Rollback

_TODO (PR 7): vorige image-tag, database-migraties die niet terug kunnen._

## Backup

_TODO (PR 7): dagelijkse dump, locatie, retentie._

## Restore

_TODO (PR 7): de geteste restore-procedure, met tijdmeting._

## Horizon en queues

_TODO (PR 7): dashboard, `horizon:terminate` na deploy, wat te doen bij een
vastgelopen worker._

## Incidenten

_TODO: waar je kijkt (logs, Horizon, healthcheck) en wie je waarschuwt._
