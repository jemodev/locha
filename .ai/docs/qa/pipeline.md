# Pipeline de calidad completo

El ciclo que cierra cualquier trabajo importante. Sin verde, no hay
commit que valga. Todo corre en local con Laravel Herd (sin Sail):
`composer ...` y `php artisan ...` directamente.

## El ciclo

```
1. composer qa
   └─ rector:dry → pint --dirty → phpstan L8 → pest (+coverage clover)
2. ¿rector:dry propone cambios? → composer rector → repetir 1
3. ./sonar.sh                       ← envía análisis + coverage a Sonar
4. Consultar issues abiertos (API):
   SONAR_TOKEN=$(awk -F= '/^SONAR_TOKEN=/{print $2; exit}' .env) \
   && curl -s -u "$SONAR_TOKEN:" \
      "http://localhost:9000/api/issues/search?componentKeys=locha&statuses=OPEN&resolved=false"
5. ¿Issues? → corregir (respetando .ai/docs/) → volver a 1
6. 0 issues → commit (skill conventional-commits)
```

## Notas

- Coverage: el script `test` activa `XDEBUG_MODE=coverage`. En Herd,
  habilita Xdebug (Herd Pro → PHP → Xdebug) o instala PCOV; sin driver,
  Pest avisa y `coverage.xml` no se genera.
- El análisis de Sonar es asíncrono: tras `sonar.sh`, espera ~20s
  antes de consultar la API.
- El dashboard humano: http://localhost:9000/dashboard?id=locha
- Scripts individuales: `composer pint`, `composer pint:all`,
  `composer phpstan`, `composer rector`, `composer test`,
  `composer test:fast`, `composer test:arch`.

## Reglas

- No se commitea con cualquier paso en rojo.
- Un issue de Sonar no se silencia ("won't fix") sin decisión humana.
- Corregir un issue rompiendo la arquitectura no es corregir: las
  convenciones de `.ai/docs/` mandan también durante las correcciones.
