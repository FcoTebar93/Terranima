# Terrànima

Portal de acompañamiento para **familias** y **profesionales** (educación canina, nutrición y psicología): citas, plan/bonos, Dog Café, expediente de animales, documentos y chat.

---

## Stack

| Capa | Tecnología | Motivo |
|------|------------|--------|
| **UI** | React 18 + Vite 6 + Tailwind 4 | SPA rápida, tipada en TSX, build embebible en WordPress |
| **Componentes** | Radix / shadcn-style + Lucide | Accesibilidad y UI consistente sin acoplar al tema WP |
| **CMS / API** | WordPress 6.7 (PHP 8.2) + plugin `terranima-profile` | Auth, usuarios, media y admin ya conocidos por el equipo; dominio en plugin |
| **Datos** | CPTs + user meta + tablas chat + options | Encaja en WP sin microservicios; Dog Café y planes viven junto a citas |
| **Local** | Docker Compose (MySQL 8 + WP + WP-CLI) | Mismo entorno que producción-like en `:8088` |

La SPA **no** sustituye el sitio público: solo el área autenticada en `/profile`. WordPress sirve el HTML del build e inyecta `window.__TERRANIMA__` (URL REST, nonce, base del portal).

---

## Arquitectura

```
Navegador  →  /profile
                │
                ▼
         Plugin Terranima Profile
         (sirve dist/index.html + bootstrap)
                │
                ▼
         React SPA (src/app)
                │
                ▼
         REST  /wp-json/terranima/v1/*
                │
                ▼
         PHP (citas, planes, Dog Café, chat, docs, animales…)
```

| Pieza | Ubicación |
|-------|-----------|
| Código UI | `src/app/` |
| Cliente API | `src/app/api/terranima.ts` |
| Plugin WP | `wordpress-plugin/terranima-profile/` |
| Build servido | `wordpress-plugin/terranima-profile/dist/` (`npm run build`) |
| REST | namespace `terranima/v1` |
| Docker | `docker-compose.yml` (plugin montado en vivo) |

**Persistencia principal**

- CPTs: animales, citas, planes/bonos, documentos, sesiones Dog Café (`terranima_dc_sesion`)
- Roles / meta de familia y profesionales
- Tablas propias de chat
- Grupos Dog Café en option WP; documentos en carpeta privada de uploads

**Dos modos de UI**

1. **Embebido en WP** (`window.__TERRANIMA__` presente) → API real.
2. **`npm run dev` sin WP** → login y datos demo locales.

---

## Roles

| Rol Terranima | Quién | Especialidad |
|---------------|-------|--------------|
| Familia | Tutores / núcleo familiar | — |
| Educador | Profesional | Educación canina |
| Nutricionista | Profesional | Nutrición |
| Psicóloga | Profesional | Psicología |

La asignación familia ↔ profesionales (y el grupo Dog Café) se gestiona desde wp-admin y, en parte, desde el portal (p. ej. el educador asigna el grupo Dog Café en el caso).

---

## Secciones del portal

### Familia

| Sección | Qué hace |
|---------|----------|
| **Inicio** | Resumen, próxima cita, planes/bonos, aviso Dog Café si falta grupo |
| **Mis animales** | Expediente de animales de la familia |
| **Citas** | Pedir / ver citas (educación, nutrición, psicología individual); próximas e historial; Dog Café solo lectura |
| **Documentos** | Informes y archivos del equipo |
| **Chats** | Conversación con el equipo; acceso a **Urgencias** (aviso por email) |

La psicología **individual** se solicita como cita normal y **no** descuenta el plan (se paga aparte). El **Dog Café** es terapia grupal del plan: la familia no la pide ni la reprograma.

### Profesional

| Sección | Qué hace |
|---------|----------|
| **Casos** | Familias asignadas, ficha/animales, equipo; educador asigna grupo Dog Café |
| **Citas** | Solicitudes, agenda, programar; psicóloga gestiona sesiones Dog Café (programar / serie / reprogramar) |
| **Documentos** | Informes por familia |
| **Chats** | Chat con familias y canal de equipo |

---

## Dominios funcionales (resumen)

- **Citas** — flujo pendiente → confirmada; reprogramación / propuestas; horizonte típico 30 días (salvo histórico).
- **Plan de acompañamiento** — educación (pack), nutrición (4), terapia de grupo / Dog Café (12). Bonos sueltos: nutrición y grupos de desarrollo.
- **Dog Café** — grupos A–J (máx. 15 familias); sesiones con fecha/hora concretas; cupo al pasar la fecha; recordatorio email a 3 días.
- **Grupos de desarrollo** — citas de educación canina con bono propio (distintos del Dog Café).
- **Animales, documentos, chat, urgencias** — CRUD / mensajería / email según rol.

---

## Arranque local

### Solo UI (demo)

```bash
npm i
npm run dev
```

Abre Vite (puerto por defecto 5173). Cuentas demo, contraseña `1234`:

| Email | Rol |
|-------|-----|
| `maria@ejemplo.com` | Familia |
| `carlos@ejemplo.com` | Familia |
| `laura@terranima.com` | Educadora |
| `noelia@terranima.com` | Nutricionista |
| `clara@terranima.com` | Psicóloga |

### WordPress + API real

```bash
npm run build
docker compose up -d
```

1. WordPress: [http://localhost:8088](http://localhost:8088) — instalar si es la primera vez, activar **Terranima Profile**, permalinks “nombre de la entrada”.
2. Portal: [http://localhost:8088/profile](http://localhost:8088/profile).
3. Datos demo (opcional):

```bash
npm run wp:seed
```

Otros scripts útiles: `npm run wp:down`, `npm run wp:logs`, `npm run wp:smoke-persist`.

Smoke de features del plugin (con stack arriba):

```bash
docker compose run --rm wpcli wp eval-file wp-content/plugins/terranima-profile/bin/smoke-features.php
```

---

## Estructura del repo

```
src/app/                          # SPA React
wordpress-plugin/terranima-profile/
  includes/                       # Dominio PHP + REST
  bin/                            # Seeds y smokes
  dist/                           # Build (generado)
docker/                           # MU-plugins e ini locales
docker-compose.yml
```

---

## Documentación adicional

- Manual de usuario (PDF / generador): carpeta `docs/` cuando esté disponible en el entorno.
)
