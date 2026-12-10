-- Esquema inicial de Feria del Ingenio UTH. Usar en una base vacía.
PRAGMA foreign_keys = ON;
BEGIN;
CREATE TABLE "migrations" ("id" integer primary key autoincrement not null, "migration" varchar not null, "batch" integer not null);
CREATE TABLE "users" ("id" integer primary key autoincrement not null, "name" varchar not null, "email" varchar not null, "email_verified_at" datetime, "password" varchar not null, "remember_token" varchar, "created_at" datetime, "updated_at" datetime, "rol" varchar not null default 'judge', "habilitado" tinyint(1) not null default '1');
CREATE TABLE "password_reset_tokens" ("email" varchar not null, "token" varchar not null, "created_at" datetime, primary key ("email"));
CREATE TABLE "sessions" ("id" varchar not null, "user_id" integer, "ip_address" varchar, "user_agent" text, "payload" text not null, "last_activity" integer not null, primary key ("id"));
CREATE TABLE "cache" ("key" varchar not null, "value" text not null, "expiration" integer not null, primary key ("key"));
CREATE TABLE "cache_locks" ("key" varchar not null, "owner" varchar not null, "expiration" integer not null, primary key ("key"));
CREATE TABLE "jobs" ("id" integer primary key autoincrement not null, "queue" varchar not null, "payload" text not null, "attempts" integer not null, "reserved_at" integer, "available_at" integer not null, "created_at" integer not null);
CREATE TABLE "job_batches" ("id" varchar not null, "name" varchar not null, "total_jobs" integer not null, "pending_jobs" integer not null, "failed_jobs" integer not null, "failed_job_ids" text not null, "options" text, "cancelled_at" integer, "created_at" integer not null, "finished_at" integer, primary key ("id"));
CREATE TABLE "failed_jobs" ("id" integer primary key autoincrement not null, "uuid" varchar not null, "connection" text not null, "queue" text not null, "payload" text not null, "exception" text not null, "failed_at" datetime not null default CURRENT_TIMESTAMP);
CREATE TABLE ferias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    id_hoja_google TEXT NOT NULL,
    pestana_hoja TEXT NOT NULL,
    rubrica TEXT NOT NULL,
    rubrica_bloqueada INTEGER NOT NULL DEFAULT 0 CHECK (rubrica_bloqueada IN (0,1))
, "facultad" varchar, "enlace_inscripciones" text, "enlace_catalogo" text, "id_biblioteca_catalogo" varchar, "id_archivo_catalogo" varchar);
CREATE TABLE categorias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    feria_id INTEGER NOT NULL REFERENCES ferias(id),
    nombre TEXT NOT NULL,
    UNIQUE(feria_id, nombre)
);
CREATE TABLE reglas_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    categoria_id INTEGER NOT NULL REFERENCES categorias(id),
    clave_clase TEXT NOT NULL,
    clave_titulo TEXT NOT NULL DEFAULT '',
    modalidad TEXT NOT NULL DEFAULT '' CHECK (modalidad IN ('','virtual','presencial')),
    UNIQUE(categoria_id, clave_clase, clave_titulo, modalidad)
);
CREATE TABLE proyectos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    feria_id INTEGER NOT NULL REFERENCES ferias(id),
    clave_origen TEXT NOT NULL,
    huella_inscripcion TEXT NOT NULL,
    titulo TEXT NOT NULL,
    clase TEXT NOT NULL,
    docente TEXT NOT NULL,
    modalidad TEXT NOT NULL CHECK (modalidad IN ('virtual','presencial')),
    descripcion TEXT NOT NULL,
    enlace_presentacion TEXT,
    coordinador TEXT NOT NULL,
    correo TEXT NOT NULL,
    telefono TEXT NOT NULL,
    categoria_id INTEGER REFERENCES categorias(id),
    activo INTEGER NOT NULL DEFAULT 1 CHECK (activo IN (0,1)),
    categoria_manual INTEGER NOT NULL DEFAULT 0 CHECK (categoria_manual IN (0,1)),
    observacion_revision TEXT,
    nota_publicada REAL CHECK (nota_publicada BETWEEN 0 AND 100),
    publicado_en TEXT,
    UNIQUE(feria_id, clave_origen),
    UNIQUE(feria_id, huella_inscripcion)
);
CREATE TABLE asignaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL REFERENCES proyectos(id),
    juez_id INTEGER NOT NULL REFERENCES users(id),
    puntajes TEXT,
    nota_total REAL CHECK (nota_total BETWEEN 0 AND 100),
    motivo_nota_baja VARCHAR(40),
    enviado_en TEXT,
    UNIQUE(proyecto_id, juez_id)
);
CREATE TABLE avisos_resultados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL REFERENCES proyectos(id),
    canal TEXT NOT NULL CHECK (canal IN ('email','sms')),
    estado TEXT NOT NULL DEFAULT 'pending' CHECK (estado IN ('pending','sending','sent','failed')),
    intentos INTEGER NOT NULL DEFAULT 0,
    enviado_en TEXT,
    UNIQUE(proyecto_id, canal)
);
CREATE TABLE eventos_auditoria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL REFERENCES users(id),
    accion TEXT NOT NULL,
    entidad_id INTEGER NOT NULL,
    registrado_en TEXT NOT NULL
);
CREATE UNIQUE INDEX "users_email_unique" on "users" ("email");
CREATE INDEX "sessions_user_id_index" on "sessions" ("user_id");
CREATE INDEX "sessions_last_activity_index" on "sessions" ("last_activity");
CREATE INDEX "jobs_queue_index" on "jobs" ("queue");
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs" ("uuid");
CREATE INDEX asignaciones_juez ON asignaciones(juez_id);
CREATE INDEX "ferias_facultad_index" on "ferias" ("facultad");
INSERT INTO migrations (migration, batch) VALUES ('0001_01_01_000000_create_users_table', 1);
INSERT INTO migrations (migration, batch) VALUES ('0001_01_01_000001_create_cache_table', 1);
INSERT INTO migrations (migration, batch) VALUES ('0001_01_01_000002_create_jobs_table', 1);
INSERT INTO migrations (migration, batch) VALUES ('2026_01_01_000000_create_fair_schema', 1);
INSERT INTO migrations (migration, batch) VALUES ('2026_12_09_000000_traducir_esquema_feria', 1);
INSERT INTO migrations (migration, batch) VALUES ('2026_12_10_000000_agregar_fuentes_a_ferias', 1);
INSERT INTO migrations (migration, batch) VALUES ('2026_12_11_000000_agregar_motivo_nota_baja', 1);
COMMIT;
