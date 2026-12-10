CREATE TABLE IF NOT EXISTS ferias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre TEXT NOT NULL,
    id_hoja_google TEXT NOT NULL,
    pestana_hoja TEXT NOT NULL,
    rubrica TEXT NOT NULL,
    rubrica_bloqueada INTEGER NOT NULL DEFAULT 0 CHECK (rubrica_bloqueada IN (0,1))
);
CREATE TABLE IF NOT EXISTS categorias (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    feria_id INTEGER NOT NULL REFERENCES ferias(id),
    nombre TEXT NOT NULL,
    UNIQUE(feria_id, nombre)
);
CREATE TABLE IF NOT EXISTS reglas_catalogo (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    categoria_id INTEGER NOT NULL REFERENCES categorias(id),
    clave_clase TEXT NOT NULL,
    clave_titulo TEXT NOT NULL DEFAULT '',
    modalidad TEXT NOT NULL DEFAULT '' CHECK (modalidad IN ('','virtual','presencial')),
    UNIQUE(categoria_id, clave_clase, clave_titulo, modalidad)
);
CREATE TABLE IF NOT EXISTS proyectos (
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
CREATE TABLE IF NOT EXISTS asignaciones (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL REFERENCES proyectos(id),
    juez_id INTEGER NOT NULL REFERENCES users(id),
    puntajes TEXT,
    nota_total REAL CHECK (nota_total BETWEEN 0 AND 100),
    enviado_en TEXT,
    UNIQUE(proyecto_id, juez_id)
);
CREATE INDEX IF NOT EXISTS asignaciones_juez ON asignaciones(juez_id);
CREATE TABLE IF NOT EXISTS avisos_resultados (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    proyecto_id INTEGER NOT NULL REFERENCES proyectos(id),
    canal TEXT NOT NULL CHECK (canal IN ('email','sms')),
    estado TEXT NOT NULL DEFAULT 'pending' CHECK (estado IN ('pending','sending','sent','failed')),
    intentos INTEGER NOT NULL DEFAULT 0,
    enviado_en TEXT,
    UNIQUE(proyecto_id, canal)
);
CREATE TABLE IF NOT EXISTS eventos_auditoria (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER NOT NULL REFERENCES users(id),
    accion TEXT NOT NULL,
    entidad_id INTEGER NOT NULL,
    registrado_en TEXT NOT NULL
);

