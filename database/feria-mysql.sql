CREATE TABLE IF NOT EXISTS ferias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    id_hoja_google LONGTEXT NOT NULL,
    pestana_hoja LONGTEXT NOT NULL,
    rubrica LONGTEXT NOT NULL,
    rubrica_bloqueada INTEGER NOT NULL DEFAULT 0 CHECK (rubrica_bloqueada IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE TABLE IF NOT EXISTS categorias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    feria_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (feria_id) REFERENCES ferias(id),
    nombre VARCHAR(255) NOT NULL,
    UNIQUE (feria_id, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE TABLE IF NOT EXISTS reglas_catalogo (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    categoria_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id),
    clave_clase VARCHAR(375) NOT NULL,
    clave_titulo VARCHAR(375) NOT NULL DEFAULT '',
    modalidad VARCHAR(12) NOT NULL DEFAULT '' CHECK (modalidad IN ('','virtual','presencial')),
    UNIQUE (categoria_id, clave_clase, clave_titulo, modalidad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE TABLE IF NOT EXISTS proyectos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    feria_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (feria_id) REFERENCES ferias(id),
    clave_origen VARCHAR(64) NOT NULL,
    huella_inscripcion VARCHAR(64) NOT NULL,
    titulo LONGTEXT NOT NULL,
    clase LONGTEXT NOT NULL,
    docente LONGTEXT NOT NULL,
    modalidad VARCHAR(12) NOT NULL CHECK (modalidad IN ('virtual','presencial')),
    descripcion LONGTEXT NOT NULL,
    enlace_presentacion LONGTEXT,
    coordinador LONGTEXT NOT NULL,
    correo LONGTEXT NOT NULL,
    telefono LONGTEXT NOT NULL,
    categoria_id BIGINT UNSIGNED NULL,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id),
    activo INTEGER NOT NULL DEFAULT 1 CHECK (activo IN (0,1)),
    categoria_manual INTEGER NOT NULL DEFAULT 0 CHECK (categoria_manual IN (0,1)),
    observacion_revision LONGTEXT,
    nota_publicada DOUBLE CHECK (nota_publicada BETWEEN 0 AND 100),
    publicado_en LONGTEXT,
    UNIQUE (feria_id, clave_origen),
    UNIQUE (feria_id, huella_inscripcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE TABLE IF NOT EXISTS asignaciones (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id),
    juez_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (juez_id) REFERENCES users(id),
    puntajes LONGTEXT,
    nota_total DOUBLE CHECK (nota_total BETWEEN 0 AND 100),
    enviado_en LONGTEXT,
    UNIQUE (proyecto_id, juez_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE INDEX asignaciones_juez ON asignaciones(juez_id);
CREATE TABLE IF NOT EXISTS avisos_resultados (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    proyecto_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (proyecto_id) REFERENCES proyectos(id),
    canal VARCHAR(10) NOT NULL CHECK (canal IN ('email','sms')),
    estado VARCHAR(10) NOT NULL DEFAULT 'pending' CHECK (estado IN ('pending','sending','sent','failed')),
    intentos INTEGER NOT NULL DEFAULT 0,
    enviado_en LONGTEXT,
    UNIQUE (proyecto_id, canal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
CREATE TABLE IF NOT EXISTS eventos_auditoria (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES users(id),
    accion LONGTEXT NOT NULL,
    entidad_id INTEGER NOT NULL,
    registrado_en LONGTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_bin;
