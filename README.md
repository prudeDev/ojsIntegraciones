# Integraciones (ojsIntegraciones)

Plugin genérico para **OJS 3.3** que conecta OJS con servicios externos:

- **Crossref:** depósito del DOI de artículos con su revista y número (esquema 5.5.0), ROR, CRediT, financiadores, licencia, referencias, Crossmark y Cited-by.
- **Similarity Check:** envío del PDF a iThenticate y consulta del reporte.

**ORCID** usa el plugin oficial *ORCID Profile* de OJS, que se configura por API
con `issueApiWrite` (`/submissions/articles/config/orcid`). El depósito marca el
ORCID como autenticado cuando ese plugin tiene el token del autor.

No tiene pantallas dentro de OJS: se opera desde el backoffice de ECORFAN por la
API REST, con el token de un **Gestor de la revista**. Cada servicio es un
módulo independiente: si uno falla, el otro sigue funcionando.

## Identificación

| Dato | Valor |
|------|-------|
| Nombre visible | Integraciones |
| Nombre técnico | `integracionesplugin` |
| Carpeta | `plugins/generic/integraciones` |
| Categoría | Genérico (generic) |
| Clase | `IntegracionesPlugin` |

---

## Instalación

1. **Requisitos:** OJS **3.3.x**, PHP con `openssl`.
2. **`api_key_secret`** en `config.inc.php`, sección `[security]`. Es
   obligatorio: además de los tokens de API, se usa para cifrar las
   credenciales de los servicios.
   ```ini
   [security]
   api_key_secret = "una-cadena-larga-y-aleatoria"
   ```
   > ⚠️ Si cambias este valor, las credenciales guardadas dejan de poder leerse
   > y hay que volver a capturarlas.
3. **Copia** esta carpeta a `plugins/generic/integraciones` (el nombre de la
   carpeta debe ser `integraciones`).
4. **Registra la versión** desde la raíz de OJS:
   ```bash
   php lib/pkp/tools/installPluginVersion.php plugins/generic/integraciones/version.xml
   ```
5. **Habilítalo** en la revista: *Ajustes → Sitio web → Plugins → Plugins
   genéricos → "Integraciones"*.
6. **Tablas:** se crean al instalar el plugin. Si no existen, se crean solas en
   la primera llamada a `GET /submissions/integraciones/status`.

Verificación:

```bash
curl -H "Authorization: Bearer <TOKEN>" \
  "http://<host>/index.php/<revista>/api/v1/submissions/integraciones/status"
```

| Síntoma | Causa probable |
|---------|----------------|
| `404 endpointNotFound` | Plugin no habilitado en esa revista, o falta `<class>` en `version.xml` |
| `403` | Falta `Authorization: Bearer`, o el usuario no es Gestor |
| `secretsReady: false` | Falta `api_key_secret` en `config.inc.php` |
| `500` al guardar credenciales | Falta `api_key_secret` |

---

## Endpoints

Base: `/index.php/<revista>/api/v1/submissions/integraciones`

Las rutas cuelgan del recurso `submissions` porque en OJS 3.3 un plugin no puede
crear un recurso nuevo de la API.

### Estado y configuración

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/` | Estado del plugin y de cada servicio |
| GET | `/{servicio}/config` | Ajustes del servicio (`crossref` o `similarity`) |
| PUT | `/{servicio}/config` | Cambia los ajustes; `null` o `""` borra un campo |

Los campos secretos se guardan cifrados y **nunca se devuelven**: la respuesta
solo indica si están capturados (`secretsSet`).

| Servicio | Campo | Tipo | Obligatorio |
|----------|-------|------|-------------|
| `crossref` | `mode` | `test` \| `production` (por defecto `test`) | |
| | `username` | texto | ✔ |
| | `password` | secreto | ✔ |
| | `depositorName` | texto | ✔ |
| | `depositorEmail` | correo | ✔ |
| | `crossmarkPolicyDoi` | DOI de la página de política de Crossmark | |
| `similarity` | `apiUrl` | URL `https://` de la instancia de iThenticate | ✔ |
| | `apiKey` | secreto | ✔ |

```bash
curl -X PUT -H "Authorization: Bearer <TOKEN>" -H "Content-Type: application/json" \
  -d '{"mode":"test","username":"usuario","password":"clave","depositorName":"ECORFAN","depositorEmail":"doi@ejemplo.org"}' \
  "http://<host>/index.php/<revista>/api/v1/submissions/integraciones/crossref/config"
```

### Módulos

| Método | Ruta | Qué hace |
|---|---|---|
| GET | `/envios?service=&status=&count=&offset=` | Lista de envíos a los servicios |
| GET | `/envios/{envioId}` | Un envío con su bitácora |
| GET | `/crossref/articles/{submissionId}/xml` | XML de depósito (Crossref 5.5.0) sin enviarlo; `?format=json` agrega advertencias. Sin DOI responde `409` (`noArticleDoi`), igual que el depósito |
| POST | `/crossref/articles/{submissionId}/deposit` | Deposita el artículo con su revista y número (202). El DOI se registra con la URL del PDF (galerada remota; la del número, con su galerada remota); si falta responde `409` (`noPdfUrl`) con la lista en `detail` |
| GET | `/crossref/articles/{submissionId}/status` | Resultado del último depósito; `?log=1` agrega bitácora |
| GET | `/crossref/citedby?doi=&fresh=1` | Obras que citan el DOI (caché 24 h) |
| POST | `/similarity/articles/{submissionId}/check` | Envía el PDF a iThenticate (opcional `galleyId`) |
| GET | `/similarity/articles/{submissionId}/report` | Porcentaje de similitud; `?viewer=1` agrega enlace al reporte |

### Qué lleva el depósito

| Nivel | Datos |
|---|---|
| Revista | Título, abreviatura, ISSN electrónico e impreso (se valida el dígito verificador) |
| Número | Volumen, número, título si se muestra, fecha, DOI del número si tiene |
| Artículo | Título, subtítulo, autores (ORCID, afiliación con ROR, roles CRediT), resumen, fecha, páginas, financiadores, licencia (la del artículo o la de la revista), referencias, Crossmark, DOI y URL |

Si un dato no es válido (ORCID, ISSN, rol CRediT) se deja fuera y se informa en
las advertencias del XML.

### Tarea programada

`scheduledTasks.xml`, cada hora vía Acron o cron: sigue los depósitos de Crossref
y los reportes de Similarity Check pendientes, y actualiza el caché de Cited-by
de los artículos con depósito aceptado (cada artículo como máximo una vez al
día, hasta 50 consultas por ejecución).

Propiedades nuevas en el esquema: autor `rorId`, `creditRoles`; publicación
`funders`, `crossmarkUpdates` (las escribe `issueApiWrite`).

### Tablas

| Tabla | Guarda |
|-------|--------|
| `integraciones_envios` | Cada envío a un servicio: objeto, estado, identificador externo |
| `integraciones_bitacora` | Petición y respuesta resumidas de cada llamada |

---

## Notas y límites

- **Versión:** solo OJS 3.3.x.
- **Ambientes:** Crossref arranca en `test` (`test.crossref.org`). Cámbialo a
  producción solo después de probar.
- **Cited-by** solo existe en producción de Crossref.
- Cada depósito lleva un artículo; el número y la revista se depositan con él.

## Autor y licencia

- **Autor:** David Prudencio
- **Copyright:** © 2026 VLIM
- **Licencia:** GNU General Public License v3 (GPLv3). Texto completo: <https://www.gnu.org/licenses/gpl-3.0.html>.
