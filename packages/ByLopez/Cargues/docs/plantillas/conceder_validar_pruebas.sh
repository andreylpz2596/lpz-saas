#!/usr/bin/env bash
# =====================================================================================================================
# Cuenta restringida de VALIDAR (Cargues doc 12) — SOLO el servidor de PRUEBAS (MariaDB 10.11, Ubuntu 24.04, CloudPanel).
#
# Se ejecuta como root, desde una COPIA propiedad de root (nunca desde la carpeta del sitio, que el usuario web puede modificar):
#
#   install -o root -g root -m 700 /home/alpz-pruebas/htdocs/pruebas.alpz.com.co/packages/ByLopez/Cargues/docs/plantillas/conceder_validar_pruebas.sh /root/
#   less /root/conceder_validar_pruebas.sh              # revise lo que va a ejecutar
#   bash /root/conceder_validar_pruebas.sh diagnosticar # solo lectura: ¿la cuenta existe? ¿la clave del .env entra?
#   bash /root/conceder_validar_pruebas.sh aplicar      # crea/alinea la cuenta y deja EXACTAMENTE los permisos de abajo
#   bash /root/conceder_validar_pruebas.sh revertir     # elimina la cuenta (VALIDAR vuelve a bloquearse; no toca datos)
#
# Garantías:
# - Nombres FIJOS en este archivo (base, cuenta, host, tablas, procedimientos). Del .env solo se lee la CONTRASEÑA, y se exige
#   que el .env apunte a la misma base y cuenta; si no coinciden, se detiene (un .env alterado no puede redirigir los GRANT).
# - La contraseña se valida (solo letras y números, 20–64) y viaja por stdin o por un archivo temporal 600: nunca en la línea de
#   comandos (visible en `ps`) ni en el historial.
# - Acceso administrativo: socket de root de MariaDB (unix_socket, el de Ubuntu); si CloudPanel lo cambió, pide la contraseña maestra
#   que muestra `clpctl db:show:master-credentials` con un prompt sin eco. No interpreta la salida de clpctl (su formato no está
#   documentado en texto).
# - Privilegio mínimo, igual al de producción: SELECT/UPDATE en las intermedias, SELECT en las 4 tablas de guías y EXECUTE en los
#   procedimientos ACTIVOS. Sin privilegios globales, sin GRANT OPTION, sin otras bases. Host 127.0.0.1 (solo conexiones locales).
# - Solo concede EXECUTE a procedimientos SQL SECURITY INVOKER (un DEFINER daría al llamador los privilegios del definidor).
# - Repetible: REVOKE ALL + GRANT deja siempre el mismo estado; no toca otras cuentas ni la cuenta `lpzpruebas_cgval`@`%` si existiera.
# =====================================================================================================================
set -euo pipefail
umask 077

APP=/home/alpz-pruebas/htdocs/pruebas.alpz.com.co
DB=lpzpruebas
U=lpzpruebas_cgval
H=127.0.0.1
INTERMEDIAS=(bylopez_cgi_prueba_e1 bylopez_cgi_envios_completos bylopez_cgi_clientes_historicos bylopez_cgi_productos_camisetas
             bylopez_cgi_inventario_conteo bylopez_cgi_99_cartera bylopez_cgi_99_extracto bylopez_cgi_99_retiros)
NEGOCIO=(bylopez_lg_guias bylopez_lg_guia_estados_proveedor bylopez_lg_guia_estado_proveedor_eventos bylopez_lg_proveedor_transportadoras)
PROCS=(sp_cg_prueba_e1 sp_cg_envios_completos_v3 sp_cg_clientes_historicos_v2 sp_cg_productos_camisetas_v1 sp_cg_inventario_conteo_v1
       sp_cg_99_cartera_v1 sp_cg_99_extracto_v1 sp_cg_99_retiros_v1)
MODO="${1:-diagnosticar}"

fallar() { echo "DETENIDO: $*" >&2; exit 1; }

# --- 1. Quién y desde dónde -----------------------------------------------------------------------------------------
[ "$(id -u)" = 0 ] || fallar "ejecute como root."
YO="$(readlink -f "$0")"
[ "$(stat -c %u "$YO")" = 0 ] || fallar "$YO no es de root. Cópielo con: install -o root -g root -m 700 <origen> /root/"
case "$(stat -c %A "$YO")" in ?????w????|????????w?) fallar "$YO es modificable por otros usuarios.";; esac
case "$YO" in /home/*) fallar "no se ejecuta desde /home (carpeta del usuario web). Use la copia en /root.";; esac
case "$MODO" in diagnosticar|aplicar|revertir) ;; *) fallar "modo desconocido «$MODO» (diagnosticar | aplicar | revertir).";; esac

# --- 2. Datos del .env (solo lectura; se valida, no se confía) --------------------------------------------------------
ENV="$APP/.env"
[ -r "$ENV" ] || fallar "no se puede leer $ENV"
leer() { grep -E "^$1=" "$ENV" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" | tr -d '\r'; }
[ "$(leer DB_DATABASE)" = "$DB" ] || fallar "DB_DATABASE del .env no es «$DB»."
[ "$(leer CARGUES_VALIDAR_DB_USERNAME)" = "$U" ] || fallar "CARGUES_VALIDAR_DB_USERNAME del .env no es «$U»."
[ "$(leer DB_HOST)" = "$H" ] || echo "AVISO: DB_HOST del .env no es $H; la cuenta solo aceptará conexiones desde $H."
P="$(leer CARGUES_VALIDAR_DB_PASSWORD)"
[[ "$P" =~ ^[A-Za-z0-9]{20,64}$ ]] || fallar "CARGUES_VALIDAR_DB_PASSWORD debe tener solo letras y números (20–64). Cámbiela en el .env (como alpz-pruebas) y repita."

# --- 3. Acceso administrativo -----------------------------------------------------------------------------------------
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
CLI="$(command -v mariadb || command -v mysql)"
if "$CLI" --protocol=socket -uroot -N -B -e 'SELECT 1' >/dev/null 2>&1; then
  ADMIN=("$CLI" --protocol=socket -uroot)
else
  echo "El socket de root no entra. Use el usuario y la contraseña de: clpctl db:show:master-credentials"
  read -rp  "  Usuario maestro: " MU
  read -rsp "  Contraseña maestra (no se muestra): " MW; echo
  esc() { printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g'; }
  printf '[client]\nhost=127.0.0.1\nuser="%s"\npassword="%s"\n' "$(esc "$MU")" "$(esc "$MW")" > "$TMP/admin.cnf"; unset MW
  ADMIN=("$CLI" --defaults-extra-file="$TMP/admin.cnf")
  "${ADMIN[@]}" -N -B -e 'SELECT 1' >/dev/null || fallar "las credenciales maestras no entran."
fi
sql() { "${ADMIN[@]}" -N -B; }   # el SQL va por stdin

existe_tabla() { [ "$(printf "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='%s' AND TABLE_NAME='%s';" "$DB" "$1" | sql)" = 1 ]; }
seguridad_proc() { printf "SELECT SECURITY_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='%s' AND ROUTINE_NAME='%s' AND ROUTINE_TYPE='PROCEDURE';" "$DB" "$1" | sql; }
cuentas() { printf "SELECT CONCAT(User,'@',Host) FROM mysql.global_priv WHERE User='%s';" "$U" | sql; }
probar_login() {
  printf '[client]\nhost=%s\nuser=%s\npassword=%s\n' "$H" "$U" "$P" > "$TMP/validar.cnf"
  "$CLI" --defaults-extra-file="$TMP/validar.cnf" -N -B -e 'SELECT CURRENT_USER()' 2>&1 | sed -E "s/'[^']*'@/'***'@/" || true
}
mostrar_grants() { printf "SHOW GRANTS FOR '%s'@'%s';" "$U" "$H" | sql | sed -E "s/PASSWORD '[^']+'/PASSWORD '***'/"; }

echo "MariaDB $(echo 'SELECT VERSION();' | sql) · base $DB · cuenta '$U'@'$H'"

# --- 4. Modos ---------------------------------------------------------------------------------------------------------
case "$MODO" in
diagnosticar)
  C="$(cuentas)"
  if [ -z "$C" ]; then
    echo "DIAGNÓSTICO: la cuenta «$U» NO EXISTE en ningún host. El «Access denied» de VALIDAR se debe a eso (no a la clave)."
  else
    echo "DIAGNÓSTICO: la cuenta existe como: $(echo "$C" | tr '\n' ' ')"
    printf "SELECT CONCAT(User,'@',Host,' plugin=',JSON_VALUE(Priv,'\$.plugin'),' bloqueada=',IFNULL(JSON_VALUE(Priv,'\$.account_locked'),'false')) FROM mysql.global_priv WHERE User='%s';" "$U" | sql
    R="$(probar_login)"
    case "$R" in *"$U@"*) echo "La clave del .env ENTRA (CURRENT_USER = $R).";;
                 *) echo "La clave del .env NO entra: la cuenta existe pero la contraseña no coincide, está bloqueada o usa otro plugin. Detalle: $R";; esac
  fi
  echo "Cuentas anónimas (pueden tapar a la cuenta): $(echo "SELECT COUNT(*) FROM mysql.global_priv WHERE User='';" | sql)"
  for t in "${INTERMEDIAS[@]}" "${NEGOCIO[@]}"; do existe_tabla "$t" || echo "  falta la tabla $t (si es una intermedia 99: se crea al activar su tipo; repita «aplicar» después)"; done
  for p in "${PROCS[@]}"; do s="$(seguridad_proc "$p")"; [ "$s" = INVOKER ] || echo "  procedimiento $p: ${s:-NO EXISTE}"; done
  echo "Nada fue modificado."
  ;;
aplicar)
  for p in "${PROCS[@]}"; do s="$(seguridad_proc "$p")"; [ -z "$s" ] || [ "$s" = INVOKER ] || fallar "$p es SQL SECURITY $s: no se concede EXECUTE."; done
  {
    printf "CREATE USER IF NOT EXISTS '%s'@'%s' IDENTIFIED BY '%s';\n" "$U" "$H" "$P"
    printf "ALTER USER '%s'@'%s' IDENTIFIED BY '%s';\n" "$U" "$H" "$P"
    printf "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '%s'@'%s';\n" "$U" "$H"
    for t in "${INTERMEDIAS[@]}"; do if existe_tabla "$t"; then printf "GRANT SELECT, UPDATE ON \`%s\`.\`%s\` TO '%s'@'%s';\n" "$DB" "$t" "$U" "$H"; fi; done
    for t in "${NEGOCIO[@]}"; do if existe_tabla "$t"; then printf "GRANT SELECT ON \`%s\`.\`%s\` TO '%s'@'%s';\n" "$DB" "$t" "$U" "$H"; fi; done
    for p in "${PROCS[@]}"; do if [ "$(seguridad_proc "$p")" = INVOKER ]; then printf "GRANT EXECUTE ON PROCEDURE \`%s\`.\`%s\` TO '%s'@'%s';\n" "$DB" "$p" "$U" "$H"; fi; done
  } > "$TMP/aplicar.sql"
  sql < "$TMP/aplicar.sql"
  echo "Permisos de '$U'@'$H' (sin contraseña):"; mostrar_grants
  for t in "${INTERMEDIAS[@]}"; do existe_tabla "$t" || echo "  PENDIENTE: $t aún no existe (se crea al activar su tipo). Repita «aplicar» después de cargues:instalar-99."; done
  R="$(probar_login)"; case "$R" in *"$U@"*) echo "Prueba de ingreso con la clave del .env: OK ($R).";; *) fallar "la clave del .env no entra tras aplicar: $R";; esac
  if [ -n "$(printf "SELECT 1 FROM mysql.global_priv WHERE User='%s' AND Host='%%';" "$U" | sql)" ]; then echo "AVISO: existe también '$U'@'%' (no se tocó). Si nadie la usa, elimínela a mano: DROP USER '$U'@'%';"; fi
  echo "Siguiente (como alpz-pruebas): php8.3 artisan optimize:clear && php8.3 artisan cargues:proteccion-validar"
  ;;
revertir)
  printf "DROP USER IF EXISTS '%s'@'%s';\n" "$U" "$H" | sql
  echo "Cuenta '$U'@'$H' eliminada. VALIDAR queda bloqueado (falla cerrado). No se tocó ningún dato ni otra cuenta."
  ;;
esac
unset P
