-- Local schema used by the /menus route.
CREATE TABLE IF NOT EXISTS sysfat_menu_principal (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_mp_fk INT DEFAULT NULL,
    nm_menu VARCHAR(50) NOT NULL,
    ds_observacoes TEXT,
    is_public INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    created_by INT NOT NULL,
    INDEX idx_menu_parent (id_mp_fk, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sysfat_submenus (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_mp_fk INT NOT NULL,
    id_submenu_fk INT DEFAULT NULL,
    nm_submenu VARCHAR(50) NOT NULL,
    ds_observacoes TEXT,
    is_public INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME DEFAULT NULL,
    created_by INT NOT NULL,
    INDEX idx_submenu_menu (id_mp_fk, id_submenu_fk, deleted_at),
    INDEX idx_submenu_parent (id_submenu_fk, deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
