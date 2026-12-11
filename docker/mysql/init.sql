-- Inicialización de Base de Datos para Senselab Core API (FASE 46: sin credenciales literales)
-- El usuario y contraseña de aplicación se provisionan vía variables de entorno
-- MYSQL_USER / MYSQL_PASSWORD del contenedor y permisos otorgados en 02-grants.sh.

CREATE DATABASE IF NOT EXISTS `senselab_landlord_testing`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
