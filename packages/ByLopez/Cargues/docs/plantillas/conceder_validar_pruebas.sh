#!/usr/bin/env bash
# =====================================================================================================================
# Cuenta restringida de VALIDAR (Cargues doc 12) — PRUEBAS. Se ejecuta como root del servidor (CloudPanel), una vez.
#
#   sudo bash conceder_validar_pruebas.sh /home/alpz-pruebas/htdocs/pruebas.alpz.com.co
#
# - Lee usuario/contraseña de VALIDAR y la base del .env de la aplicación AL EJECUTARSE: no se escriben en este archivo ni se imprimen.
# - Usa las credenciales maestras de MariaDB que entrega CloudPanel (clpctl db:show:master-credentials) solo en memoria.
# - Privilegio mínimo: SELECT/UPDATE en las tablas intermedias, SELECT en las tablas de negocio que leen los procedimientos y EXECUTE
#   en cada procedimiento de tipo. Sin privilegios globales, sin GRANT OPTION, sin acceso a otras bases.
# - Idempotente: CREATE USER IF NOT EXISTS + ALTER USER (alinea la contraseña con el .env) + GRANT. Repetible tras instalar un tipo nuevo.
# - Solo concede EXECUTE sobre procedimientos que EXISTEN (un GRANT sobre uno inexistente falla); al final muestra SHOW GRANTS.
# =====================================================================================================================
set -euo pipefail

APP="${1:?Ruta de la aplicación (carpeta con .env)}"
ENV="$APP/.env"
[ -r "$ENV" ] || { echo "No se puede leer $ENV"; exit 1; }

leer() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"; }
DB="$(leer DB_DATABASE)"; U="$(leer CARGUES_VALIDAR_DB_USERNAME)"; P="$(leer CARGUES_VALIDAR_DB_PASSWORD)"
[ -n "$DB" ] && [ -n "$U" ] && [ -n "$P" ] || { echo "Faltan DB_DATABASE / CARGUES_VALIDAR_DB_USERNAME / CARGUES_VALIDAR_DB_PASSWORD en .env"; exit 1; }
case "$P" in *"'"*|*"\\"*) echo "La contraseña de VALIDAR contiene comillas o barras: cámbiela por una alfanumérica."; exit 1;; esac

CRED="$(clpctl db:show:master-credentials 2>/dev/null)"
MH="$(echo "$CRED" | awk -F'|' '/Host/{gsub(/ /,"",$3);print $3}')"; MP="$(echo "$CRED" | awk -F'|' '/Port/{gsub(/ /,"",$3);print $3}')"
MU="$(echo "$CRED" | awk -F'|' '/User/{gsub(/ /,"",$3);print $3}')"; MW="$(echo "$CRED" | awk -F'|' '/Password/{gsub(/ /,"",$3);print $3}')"
[ -n "$MU" ] && [ -n "$MW" ] || { echo "No se obtuvieron las credenciales maestras de CloudPanel."; exit 1; }
CNF="$(mktemp)"; trap 'rm -f "$CNF"' EXIT; chmod 600 "$CNF"
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword=%s\n' "${MH:-127.0.0.1}" "${MP:-3306}" "$MU" "$MW" > "$CNF"
sql() { mysql --defaults-extra-file="$CNF" -N -e "$1"; }

INTERMEDIAS="prueba_e1 envios_completos clientes_historicos productos_camisetas inventario_conteo 99_cartera 99_extracto 99_retiros"
NEGOCIO="bylopez_lg_guia_estados_proveedor bylopez_lg_guia_estado_proveedor_eventos bylopez_lg_guias bylopez_lg_proveedor_transportadoras"

GR="CREATE USER IF NOT EXISTS '$U'@'%' IDENTIFIED BY '$P'; ALTER USER '$U'@'%' IDENTIFIED BY '$P';"
for t in $INTERMEDIAS; do
  [ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_NAME='bylopez_cgi_$t'")" = 1 ] && GR="$GR GRANT SELECT, UPDATE ON \`$DB\`.\`bylopez_cgi_$t\` TO '$U'@'%';"
done
for t in $NEGOCIO; do
  [ "$(sql "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_NAME='$t'")" = 1 ] && GR="$GR GRANT SELECT ON \`$DB\`.\`$t\` TO '$U'@'%';"
done
# Procedimientos de los tipos registrados en el módulo (cualquier versión).
for p in $(sql "SELECT DISTINCT v.procedimiento FROM \`$DB\`.bylopez_cg_tipo_versiones v JOIN information_schema.ROUTINES r ON r.ROUTINE_SCHEMA='$DB' AND r.ROUTINE_NAME=v.procedimiento AND r.ROUTINE_TYPE='PROCEDURE'"); do
  GR="$GR GRANT EXECUTE ON PROCEDURE \`$DB\`.\`$p\` TO '$U'@'%';"
done
sql "$GR FLUSH PRIVILEGES;"
unset P MW GR

echo "Permisos de $U@% (sin contraseñas):"
sql "SHOW GRANTS FOR '$U'@'%'" | sed -E "s/IDENTIFIED BY PASSWORD '[^']+'/IDENTIFIED BY PASSWORD '***'/"
echo "Siguiente: como alpz-pruebas → php8.3 artisan optimize:clear y reintentar VALIDAR en Cargues."
