#!/usr/bin/env bash
# =====================================================================================================================
# Cuenta restringida de VALIDAR (Cargues doc 12) — SOLO el servidor de PRUEBAS (MariaDB 10.11, Ubuntu 24.04, CloudPanel). Versión 3.
#
# Se ejecuta como root, desde una COPIA propiedad de root (nunca desde la carpeta del sitio, que el usuario web puede modificar):
#
#   install -o root -g root -m 700 /home/alpz-pruebas/htdocs/pruebas.alpz.com.co/packages/ByLopez/Cargues/docs/plantillas/conceder_validar_pruebas.sh /root/
#   bash /root/conceder_validar_pruebas.sh diagnosticar     # SOLO LECTURA: cuenta, hosts, bloqueo, roles, permisos, ingreso, objetos
#   bash /root/conceder_validar_pruebas.sh simular          # SOLO LECTURA: muestra exactamente lo que «aplicar» haría
#   bash /root/conceder_validar_pruebas.sh aplicar          # respaldo → cambios → verificación; si algo falla, restaura el respaldo
#   bash /root/conceder_validar_pruebas.sh verificar        # SOLO LECTURA: privilegios efectivos + pruebas negativas de escritura
#   bash /root/conceder_validar_pruebas.sh revertir [dir]   # vuelve al estado ANTERIOR al primer «aplicar» (o al respaldo indicado)
#
# Garantías:
# - Nombres FIJOS (base, cuenta, host, tablas, procedimientos). Del .env solo se lee la CONTRASEÑA y se exige que apunte a la misma base y cuenta.
# - La contraseña se valida (solo letras y números, 20–64) y viaja por stdin o por archivos temporales 600 que se borran al salir.
# - Privilegio mínimo, igual al de producción: SELECT/UPDATE en las intermedias, SELECT en las 4 tablas de guías, EXECUTE en los
#   procedimientos. Sin privilegios globales, de base, de columna, roles ni proxies; sin GRANT OPTION. Host 127.0.0.1.
# - Solo concede EXECUTE a procedimientos SQL SECURITY INVOKER.
# - Nunca desbloquea una cuenta bloqueada ni toca roles, proxies o permisos de columna: los informa y se detiene (la causa la decide una persona).
# - Antes de cambiar nada guarda un RESPALDO privado (/root/cgval_respaldos, 700/600) del estado anterior. Primero CONCEDE lo que falta y
#   después RETIRA lo que sobra (la cuenta nunca queda con menos de lo necesario a mitad de camino). Si una sentencia o la verificación final
#   fallan, restaura el respaldo y lo comprueba.
# - «revertir» distingue: si la cuenta NO existía antes del primer «aplicar», la elimina; si existía, restaura su contraseña (hash) y sus permisos.
# =====================================================================================================================
set -euo pipefail
umask 077

# --- Constantes (no se leen de ninguna otra parte) --------------------------------------------------------------------
APP=/home/alpz-pruebas/htdocs/pruebas.alpz.com.co
DB=lpzpruebas
U=lpzpruebas_cgval
H=127.0.0.1
PUERTO=3306
RESP=/root/cgval_respaldos
# Intermedias de los tipos activos (deben existir) y de la conciliación 99 (nacen con cargues:instalar-99; si faltan quedan PENDIENTES).
INTERMEDIAS=(bylopez_cgi_prueba_e1 bylopez_cgi_envios_completos bylopez_cgi_clientes_historicos bylopez_cgi_productos_camisetas bylopez_cgi_inventario_conteo)
INTERMEDIAS_99=(bylopez_cgi_99_cartera bylopez_cgi_99_extracto bylopez_cgi_99_retiros)
NEGOCIO=(bylopez_lg_guias bylopez_lg_guia_estados_proveedor bylopez_lg_guia_estado_proveedor_eventos bylopez_lg_proveedor_transportadoras)
PROCS=(sp_cg_prueba_e1 sp_cg_envios_completos_v3 sp_cg_clientes_historicos_v2 sp_cg_productos_camisetas_v1 sp_cg_inventario_conteo_v1)
PROCS_99=(sp_cg_99_cartera_v1 sp_cg_99_extracto_v1 sp_cg_99_retiros_v1)
# Tablas que la cuenta NO debe poder leer (prueba negativa de lectura).
AJENAS=(orders customers bylopez_va_pagos)
MODO="${1:-diagnosticar}"

fallar() { echo "DETENIDO: $*" >&2; exit 1; }
titulo() { printf '\n== %s\n' "$*"; }

# --- 1. Quién y desde dónde -------------------------------------------------------------------------------------------
[ "$(id -u)" = 0 ] || fallar "ejecute como root."
YO="$(readlink -f "$0")"
[ "$(stat -c %u "$YO")" = 0 ] || fallar "$YO no es de root. Cópielo con: install -o root -g root -m 700 <origen> /root/"
case "$(stat -c %A "$YO")" in ?????w????|????????w?) fallar "$YO es modificable por otros usuarios.";; esac
case "$YO" in /home/*) fallar "no se ejecuta desde /home (carpeta del usuario web). Use la copia en /root.";; esac
case "$MODO" in diagnosticar|simular|aplicar|verificar|revertir) ;; *) fallar "modo desconocido «$MODO» (diagnosticar | simular | aplicar | verificar | revertir).";; esac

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
CLI="$(command -v mariadb || command -v mysql || true)"
[ -n "$CLI" ] || fallar "no se encontró el cliente mariadb (ni mysql) en el PATH."
if "$CLI" --protocol=socket -uroot -N -B -e 'SELECT 1' >/dev/null 2>&1; then
  ADMIN=("$CLI" --protocol=socket -uroot)
else
  echo "El socket de root no entra. Use el usuario y la contraseña de: clpctl db:show:master-credentials"
  read -rp  "  Usuario maestro: " MU
  read -rsp "  Contraseña maestra (no se muestra): " MW; echo
  esc() { printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g'; }
  printf '[client]\nhost=127.0.0.1\nport=%s\nuser="%s"\npassword="%s"\n' "$PUERTO" "$(esc "$MU")" "$(esc "$MW")" > "$TMP/admin.cnf"; unset MW
  ADMIN=("$CLI" --defaults-extra-file="$TMP/admin.cnf")
  "${ADMIN[@]}" -N -B -e 'SELECT 1' >/dev/null || fallar "las credenciales maestras no entran."
fi
sql() { "${ADMIN[@]}" -N -B | tr -d '\r'; }   # el SQL va por stdin (sin \r: salida idéntica en cualquier cliente)
uno() { printf '%s\n' "$1" | sql; }
VERSION="$(uno 'SELECT VERSION();')"

# --- 4. Lectura del estado (solo SELECT sobre mysql.* e information_schema) ------------------------------------------
existe_tabla() { [ "$(uno "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB' AND TABLE_NAME='$1';")" = 1 ]; }
seguridad_proc() { uno "SELECT SECURITY_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$DB' AND ROUTINE_NAME='$1' AND ROUTINE_TYPE='PROCEDURE';"; }
existe_cuenta() { [ "$(uno "SELECT COUNT(*) FROM mysql.global_priv WHERE User='$U' AND Host='$H';")" = 1 ]; }
dato_cuenta() { uno "SELECT IFNULL(JSON_VALUE(Priv,'\$.$1'),'') FROM mysql.global_priv WHERE User='$U' AND Host='$H';"; }
# account_locked vale true (10.5+) o 1 (10.4) según la versión: se normaliza.
cuenta_bloqueada() { case "$(dato_cuenta account_locked)" in true|1) return 0;; *) return 1;; esac; }

# Estado de privilegios de la cuenta, una línea por objeto: tipo<TAB>objeto<TAB>privilegios.
estado_sql() {
  sql <<SQL
SELECT 'global', '*.*', JSON_VALUE(Priv,'\$.access') FROM mysql.global_priv WHERE User='$U' AND Host='$H' AND JSON_VALUE(Priv,'\$.access') <> '0'
UNION ALL SELECT 'db', Db, IF(Grant_priv='Y','grant','') FROM mysql.db WHERE User='$U' AND Host='$H'
UNION ALL SELECT 'tabla', CONCAT(Db,'.',Table_name), Table_priv FROM mysql.tables_priv WHERE User='$U' AND Host='$H' AND Table_priv <> ''
UNION ALL SELECT 'columna', CONCAT(Db,'.',Table_name), Column_priv FROM mysql.tables_priv WHERE User='$U' AND Host='$H' AND Column_priv <> ''
UNION ALL SELECT 'columna', CONCAT(Db,'.',Table_name,'.',Column_name), Column_priv FROM mysql.columns_priv WHERE User='$U' AND Host='$H'
UNION ALL SELECT 'rutina', CONCAT(Db,'.',Routine_name,'.',Routine_type), Proc_priv FROM mysql.procs_priv WHERE User='$U' AND Host='$H'
UNION ALL SELECT 'rol', Role, IF(Admin_option='Y','admin','') FROM mysql.roles_mapping WHERE User='$U' AND Host='$H'
UNION ALL SELECT 'proxy', CONCAT(Proxied_user,'@',Proxied_host), '' FROM mysql.proxies_priv WHERE User='$U' AND Host='$H';
SQL
}

declare -A ACT_T ACT_R DES_T DES_R
OTROS=()
leer_estado() {
  ACT_T=(); ACT_R=(); OTROS=()
  while IFS=$'\t' read -r tipo obj privs; do
    [ -n "$tipo" ] || continue
    case "$tipo" in
      tabla) ACT_T["$obj"]="$privs";;
      rutina) ACT_R["$obj"]="$privs";;
      *) OTROS+=("$tipo"$'\t'"$obj"$'\t'"$privs");;
    esac
  done < <(estado_sql)
}

PENDIENTES=(); FALTAN_REQ=(); NO_INVOKER=()
leer_objetos() {
  DES_T=(); DES_R=(); PENDIENTES=(); FALTAN_REQ=(); NO_INVOKER=()
  local t p s
  for t in "${INTERMEDIAS[@]}"; do if existe_tabla "$t"; then DES_T["$DB.$t"]="Select,Update"; else FALTAN_REQ+=("tabla $t"); fi; done
  for t in "${INTERMEDIAS_99[@]}"; do if existe_tabla "$t"; then DES_T["$DB.$t"]="Select,Update"; else PENDIENTES+=("tabla $t"); fi; done
  for t in "${NEGOCIO[@]}"; do if existe_tabla "$t"; then DES_T["$DB.$t"]="Select"; else FALTAN_REQ+=("tabla $t"); fi; done
  for p in "${PROCS[@]}" "${PROCS_99[@]}"; do
    s="$(seguridad_proc "$p")"
    case "$s" in
      INVOKER) DES_R["$DB.$p.PROCEDURE"]="Execute";;
      "") if [[ " ${PROCS_99[*]} " == *" $p "* ]]; then PENDIENTES+=("procedimiento $p"); else FALTAN_REQ+=("procedimiento $p"); fi;;
      *) NO_INVOKER+=("$p ($s)");;
    esac
  done
}

# Nombre SQL de cada privilegio de tables_priv / procs_priv.
nombre_sql() {
  case "$1" in
    Grant) echo 'GRANT OPTION';; 'Create View') echo 'CREATE VIEW';; 'Show view') echo 'SHOW VIEW';; 'Delete versioning rows') echo 'DELETE HISTORY';;
    'Alter Routine') echo 'ALTER ROUTINE';; *) echo "${1^^}";;
  esac
}
# Elementos de la lista $1 (separada por comas) que no están en $2.
resta() { local a x out=(); IFS=',' read -ra a <<<"$1"; for x in "${a[@]}"; do [ -z "$x" ] || [[ ",$2," == *",$x,"* ]] || out+=("$x"); done; local IFS=','; echo "${out[*]}"; }
lista_sql() { local a x out=(); IFS=',' read -ra a <<<"$1"; for x in "${a[@]}"; do out+=("$(nombre_sql "$x")"); done; local IFS=','; echo "${out[*]}" | sed 's/,/, /g'; }
objeto_sql() { printf '`%s`.`%s`' "${1%%.*}" "${1#*.}"; }

CONCEDER=(); RETIRAR=(); BLOQUEOS=()
calcular_plan() {
  CONCEDER=(); RETIRAR=(); BLOQUEOS=()
  local k falta sobra linea tipo obj privs nom
  for linea in "${OTROS[@]}"; do
    IFS=$'\t' read -r tipo obj privs <<<"$linea"
    case "$tipo" in
      global) RETIRAR+=("REVOKE ALL PRIVILEGES ON *.* FROM '$U'@'$H';" "REVOKE GRANT OPTION ON *.* FROM '$U'@'$H';");;
      db) RETIRAR+=("REVOKE ALL PRIVILEGES ON \`$obj\`.* FROM '$U'@'$H';"); if [ "$privs" = grant ]; then RETIRAR+=("REVOKE GRANT OPTION ON \`$obj\`.* FROM '$U'@'$H';"); fi;;
      rol) BLOQUEOS+=("tiene el ROL «$obj» concedido (hereda sus permisos). Revíselo: SHOW GRANTS FOR '$obj';");;
      proxy) BLOQUEOS+=("puede actuar como PROXY de $obj.");;
      columna) BLOQUEOS+=("tiene permisos de COLUMNA en $obj ($privs).");;
    esac
  done
  for k in "${!DES_T[@]}"; do falta="$(resta "${DES_T[$k]}" "${ACT_T[$k]:-}")"; [ -z "$falta" ] || CONCEDER+=("GRANT $(lista_sql "$falta") ON $(objeto_sql "$k") TO '$U'@'$H';"); done
  for k in "${!ACT_T[@]}"; do sobra="$(resta "${ACT_T[$k]}" "${DES_T[$k]:-}")"; [ -z "$sobra" ] || RETIRAR+=("REVOKE $(lista_sql "$sobra") ON $(objeto_sql "$k") FROM '$U'@'$H';"); done
  for k in "${!DES_R[@]}"; do falta="$(resta "${DES_R[$k]}" "${ACT_R[$k]:-}")"; nom="${k%.*}"; [ -z "$falta" ] || CONCEDER+=("GRANT $(lista_sql "$falta") ON PROCEDURE $(objeto_sql "$nom") TO '$U'@'$H';"); done
  for k in "${!ACT_R[@]}"; do sobra="$(resta "${ACT_R[$k]}" "${DES_R[$k]:-}")"; nom="${k%.*}"; [ -z "$sobra" ] || RETIRAR+=("REVOKE $(lista_sql "$sobra") ON ${k##*.} $(objeto_sql "$nom") FROM '$U'@'$H';"); done
}

# ¿El estado leído es EXACTAMENTE el deseado? (sin ningún otro privilegio)
estado_exacto() {
  local k
  [ "${#OTROS[@]}" -eq 0 ] || return 1
  [ "${#ACT_T[@]}" -eq "${#DES_T[@]}" ] && [ "${#ACT_R[@]}" -eq "${#DES_R[@]}" ] || return 1
  for k in "${!DES_T[@]}"; do [ "${ACT_T[$k]:-}" = "${DES_T[$k]}" ] || return 1; done
  for k in "${!DES_R[@]}"; do [ "${ACT_R[$k]:-}" = "${DES_R[$k]}" ] || return 1; done
}

# --- 5. Ingreso y privilegios EFECTIVOS como la cuenta -----------------------------------------------------------------
como_validar() {
  printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword=%s\n' "$H" "$PUERTO" "$U" "$P" > "$TMP/validar.cnf"
  local out
  if out="$(printf '%s\n' "$1" | "$CLI" --defaults-extra-file="$TMP/validar.cnf" -N -B 2>&1 | tr -d '\r')"; then echo "OK ${out}"; else echo "$out" | sed -E "s/'[^']*'@/'***'@/g" | head -1; fi
}
probar_login() { como_validar 'SELECT CURRENT_USER(), IFNULL(CURRENT_ROLE(),"-");'; }
ingreso_exacto() { [ "$(probar_login)" = "OK $U@$H"$'\t'"-" ]; }

FALLAS=0
esperar() {   # esperar <OK|codigo> <descripción> <sql>
  local r; r="$(como_validar "$3")"
  if { [ "$1" = OK ] && [[ "$r" == OK* ]]; } || { [ "$1" != OK ] && [[ "$r" == *"ERROR $1"* ]]; }; then echo "  ok    $2"; else echo "  FALLA $2 → $r"; FALLAS=$((FALLAS + 1)); fi
}
columna1() { uno "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$DB' AND TABLE_NAME='$1' ORDER BY ORDINAL_POSITION LIMIT 1;"; }

verificar_efectivos() {
  local t c k r n n2 visibles
  FALLAS=0
  titulo "Privilegios efectivos de '$U'@'$H' (las pruebas usan WHERE 1=0 o LIMIT 0: no cambian datos)"
  r="$(probar_login)"
  if [ "$r" = "OK $U@$H"$'\t'"-" ]; then echo "  ok    ingreso con la clave del .env: CURRENT_USER = $U@$H, sin rol activo"; else echo "  FALLA ingreso exacto ($U@$H, sin rol) → $r"; FALLAS=$((FALLAS + 1)); return 0; fi
  for k in "${!DES_T[@]}"; do
    t="${k#*.}"; c="$(columna1 "$t")"
    esperar OK "lee $t" "SELECT 1 FROM \`$DB\`.\`$t\` LIMIT 0;"
    if [ "${DES_T[$k]}" = "Select,Update" ]; then
      esperar OK   "actualiza la intermedia $t"     "UPDATE \`$DB\`.\`$t\` SET \`$c\` = \`$c\` WHERE 1=0;"
      esperar 1142 "NO inserta en la intermedia $t" "INSERT INTO \`$DB\`.\`$t\` SELECT * FROM \`$DB\`.\`$t\` WHERE 1=0;"
      esperar 1142 "NO borra de la intermedia $t"   "DELETE FROM \`$DB\`.\`$t\` WHERE 1=0;"
    else
      esperar 1142 "NO inserta en la tabla de negocio $t" "INSERT INTO \`$DB\`.\`$t\` SELECT * FROM \`$DB\`.\`$t\` WHERE 1=0;"
      esperar 1142 "NO actualiza la tabla de negocio $t"  "UPDATE \`$DB\`.\`$t\` SET \`$c\` = \`$c\` WHERE 1=0;"
      esperar 1142 "NO borra de la tabla de negocio $t"   "DELETE FROM \`$DB\`.\`$t\` WHERE 1=0;"
    fi
  done
  for t in "${AJENAS[@]}"; do if existe_tabla "$t"; then esperar 1142 "NO lee $t" "SELECT 1 FROM \`$DB\`.\`$t\` LIMIT 0;"; fi; done
  esperar 1044 "NO crea tablas (ni temporales) en $DB" "CREATE TEMPORARY TABLE \`$DB\`.\`cgval_prueba_negativa\` (i INT);"
  esperar 1142 "NO lee la base mysql"                  "SELECT 1 FROM mysql.global_priv LIMIT 0;"
  visibles="$(como_validar "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$DB';")"
  if [ "$visibles" = "OK ${#DES_R[@]}" ]; then echo "  ok    ve exactamente ${#DES_R[@]} procedimientos (los que puede ejecutar)"; else echo "  FALLA procedimientos visibles: esperados ${#DES_R[@]} → $visibles"; FALLAS=$((FALLAS + 1)); fi
  # La única línea global admitida es «GRANT USAGE ON *.*» (cuenta sin privilegios globales).
  n="$(como_validar 'SHOW GRANTS;' | grep -ciE 'ALL PRIVILEGES|GRANT OPTION|ON \*\.\*' || true)"
  n2="$(como_validar 'SHOW GRANTS;' | grep -ciE 'GRANT USAGE ON \*\.\*' || true)"
  if [ "$n" = "$n2" ]; then echo "  ok    sin privilegios globales, ALL PRIVILEGES ni GRANT OPTION"; else echo "  FALLA SHOW GRANTS tiene privilegios globales o GRANT OPTION"; FALLAS=$((FALLAS + 1)); fi
  echo "  Resultado: $([ "$FALLAS" -eq 0 ] && echo 'TODO CORRECTO' || echo "$FALLAS FALLA(S)")"
}

# --- 6. Respaldo y restauración ----------------------------------------------------------------------------------------
respaldar() {   # crea $RESP/<fecha>-<motivo> (700, archivos 600) y escribe su ruta
  install -d -m 700 "$RESP"
  local dir; dir="$RESP/$(date +%Y%m%d-%H%M%S)-$1"
  install -d -m 700 "$dir"
  if existe_cuenta; then
    echo si > "$dir/existia"
    uno "SHOW CREATE USER '$U'@'$H';" | sed 's/$/;/' > "$dir/crear_usuario.sql"
    uno "SHOW GRANTS FOR '$U'@'$H';" | sed 's/$/;/' > "$dir/permisos.sql"
  else
    echo no > "$dir/existia"
  fi
  estado_sql | sort > "$dir/estado.txt"
  chmod 600 "$dir"/*
  if [ ! -e "$RESP/ESTADO_ORIGINAL" ]; then echo "$dir" > "$RESP/ESTADO_ORIGINAL"; chmod 600 "$RESP/ESTADO_ORIGINAL"; fi
  echo "$dir"
}

restaurar() {   # restaurar <dir>: deja la cuenta como estaba en el respaldo y lo comprueba
  local dir="$1"
  { printf "DROP USER IF EXISTS '%s'@'%s';\n" "$U" "$H"
    if [ "$(cat "$dir/existia")" = si ]; then cat "$dir/crear_usuario.sql" "$dir/permisos.sql"; fi
  } | sql || return 1
  if [ "$(cat "$dir/existia")" = si ]; then existe_cuenta || return 1; else ! existe_cuenta || return 1; fi
  [ "$(estado_sql | sort)" = "$(cat "$dir/estado.txt")" ]
}

# --- 7. Informe -------------------------------------------------------------------------------------------------------
informe_cuenta() {
  titulo "Cuenta «$U» (MariaDB $VERSION, base $DB)"
  local todas plugin bloqueada cambio r linea
  todas="$(uno "SELECT CONCAT(User,'@',Host) FROM mysql.global_priv WHERE User='$U';")"
  if [ -z "$todas" ]; then
    echo "  NO EXISTE en ningún host. El «Access denied» de VALIDAR se debe a eso, no a la clave."
  else
    echo "  Existe como: $(echo "$todas" | tr '\n' ' ')"
    [ "$todas" = "$U@$H" ] || echo "  AVISO: hay cuentas con el mismo nombre en otros hosts; no se tocan (VALIDAR usa la de $H)."
  fi
  if existe_cuenta; then
    plugin="$(dato_cuenta plugin)"; bloqueada=false; cuenta_bloqueada && bloqueada=true; cambio="$(dato_cuenta password_last_changed)"
    echo "  '$U'@'$H': plugin=${plugin:-mysql_native_password} · bloqueada=$bloqueada · contraseña vencida=$([ "$cambio" = 0 ] && echo sí || echo no)"
    if [ "$bloqueada" = true ]; then
      echo "  BLOQUEADA con ACCOUNT LOCK: alguien la bloqueó a propósito. Este script NO la desbloquea. Averigüe quién y por qué; si corresponde,"
      echo "  desbloquéela a mano (ALTER USER '$U'@'$H' ACCOUNT UNLOCK;) y repita el diagnóstico."
    fi
    r="$(probar_login)"
    case "$r" in
      "OK $U@$H"$'\t'"-") echo "  La clave del .env ENTRA y la sesión es exactamente $U@$H, sin rol activo.";;
      OK*) echo "  La clave entra pero la sesión NO es la esperada ($r): otra cuenta (otro host o anónima) la está tapando.";;
      *"ERROR 4151"*|*locked*) echo "  Ingreso rechazado: cuenta BLOQUEADA ($r). Puede ser ACCOUNT LOCK o el límite max_password_errors=$(uno 'SELECT @@max_password_errors;').";;
      *"ERROR 1862"*|*xpired*) echo "  Ingreso rechazado: contraseña VENCIDA ($r).";;
      *) echo "  La clave del .env NO entra ($r): la contraseña guardada en MariaDB es otra.";;
    esac
  fi
  echo "  Cuentas anónimas (pueden tapar a la cuenta): $(uno "SELECT COUNT(*) FROM mysql.global_priv WHERE User='';")"
  if [ "$(printf '%s\n' 10.11 "${VERSION%%-*}" | sort -V | head -1)" = 10.11 ]; then
    echo "  Permisos de PUBLIC (los hereda toda cuenta) sobre $DB: base $(uno "SELECT COUNT(*) FROM mysql.db WHERE User='PUBLIC' AND Db IN ('$DB','%');") · tablas $(uno "SELECT COUNT(*) FROM mysql.tables_priv WHERE User='PUBLIC' AND Db='$DB';") (deben ser 0 y 0)"
  fi
  titulo "Privilegios registrados de '$U'@'$H'"
  if existe_cuenta; then uno "SHOW GRANTS FOR '$U'@'$H';" | sed -E "s/PASSWORD '[^']+'/PASSWORD '***'/" | sed 's/^/  /'; else echo "  (la cuenta no existe)"; fi
  for linea in "${OTROS[@]}"; do echo "  HEREDADO / FUERA DEL MÍNIMO: $(echo "$linea" | tr '\t' ' ')"; done
  titulo "Objetos"
  if [ "${#FALTAN_REQ[@]}" -eq 0 ]; then echo "  Tablas y procedimientos de los tipos activos: completos."; else printf '  FALTA (obligatorio): %s\n' "${FALTAN_REQ[@]}"; fi
  if [ "${#PENDIENTES[@]}" -gt 0 ]; then printf '  PENDIENTE (nace con cargues:instalar-99; repita «aplicar» después): %s\n' "${PENDIENTES[@]}"; fi
  if [ "${#NO_INVOKER[@]}" -gt 0 ]; then printf '  NO INVOKER (no se le concederá EXECUTE): %s\n' "${NO_INVOKER[@]}"; fi
}

PLAN_N=0
mostrar_plan() {
  titulo "Plan (en este orden; la contraseña no se muestra)"
  local s
  PLAN_N=0
  if ! existe_cuenta; then echo "  CREATE USER '$U'@'$H' IDENTIFIED BY '***';"; PLAN_N=1
  elif ! ingreso_exacto; then echo "  ALTER USER '$U'@'$H' IDENTIFIED BY '***';   ← la clave guardada no es la del .env"; PLAN_N=1; fi
  for s in "${CONCEDER[@]}"; do echo "  $s"; PLAN_N=$((PLAN_N + 1)); done
  for s in "${RETIRAR[@]}"; do echo "  $s"; PLAN_N=$((PLAN_N + 1)); done
  [ "$PLAN_N" -gt 0 ] || echo "  Nada que cambiar: la cuenta ya tiene exactamente los permisos mínimos."
}

impedimentos() {   # motivos para NO modificar (se informan y se detiene)
  local m=()
  if existe_cuenta; then
    ! cuenta_bloqueada || m+=("la cuenta está BLOQUEADA (ACCOUNT LOCK). No se desbloquea automáticamente: determine la causa.")
    case "$(dato_cuenta plugin)" in ''|mysql_native_password) ;; *) m+=("la cuenta usa el plugin «$(dato_cuenta plugin)»; cambiar la clave lo reemplazaría.");; esac
  fi
  [ "${#FALTAN_REQ[@]}" -eq 0 ] || m+=("faltan objetos obligatorios: ${FALTAN_REQ[*]}")
  [ "${#NO_INVOKER[@]}" -eq 0 ] || m+=("procedimientos que no son INVOKER: ${NO_INVOKER[*]}")
  [ "${#BLOQUEOS[@]}" -eq 0 ] || m+=("${BLOQUEOS[@]}")
  if [ "${#m[@]}" -gt 0 ]; then printf '  IMPEDIMENTO: %s\n' "${m[@]}"; return 1; fi
}

confirmar() {
  [ "${CONFIRMAR:-}" = "$1" ] && return 0
  local r=""; read -rp "Escriba $1 para continuar (otra cosa cancela): " r < /dev/tty || r=""
  [ "$r" = "$1" ] || fallar "cancelado. Nada fue modificado."
}

# --- 8. Modos ---------------------------------------------------------------------------------------------------------
leer_objetos; leer_estado; calcular_plan

case "$MODO" in
diagnosticar)
  informe_cuenta
  if existe_cuenta && ingreso_exacto; then verificar_efectivos; fi
  titulo "Siguiente paso"; echo "  bash $YO simular   (muestra lo que haría «aplicar», sin cambiar nada)"
  echo; echo "Nada fue modificado."
  ;;
simular)
  informe_cuenta
  mostrar_plan
  titulo "Comprobaciones previas"; if impedimentos; then echo "  Sin impedimentos: «aplicar» puede ejecutarse."; fi
  echo; echo "SIMULACIÓN: nada fue modificado."
  ;;
verificar)
  existe_cuenta || fallar "la cuenta '$U'@'$H' no existe."
  if estado_exacto; then echo "Permisos registrados: EXACTAMENTE los mínimos."; else echo "Permisos registrados: DIFIEREN de los mínimos (vea «simular»)."; fi
  verificar_efectivos
  echo; echo "Nada fue modificado."
  ;;
aplicar)
  informe_cuenta
  mostrar_plan
  titulo "Comprobaciones previas"; impedimentos || fallar "no se modificó nada."
  echo "  Sin impedimentos."
  if [ "$PLAN_N" -eq 0 ]; then
    verificar_efectivos
    [ "$FALLAS" -eq 0 ] || fallar "no hay nada que cambiar pero la verificación encontró fallas; revise el informe."
    echo; echo "Nada fue modificado."; exit 0
  fi
  confirmar APLICAR
  DIR="$(respaldar antes-de-aplicar)"
  echo "Respaldo del estado anterior: $DIR"
  trap 'echo; echo "Interrumpido: restaurando el respaldo…"; if restaurar "$DIR"; then echo "Restaurado."; else echo "LA RESTAURACIÓN FALLÓ: revise $DIR"; fi; exit 1' INT TERM
  ROTO=""
  if ! existe_cuenta; then printf "CREATE USER '%s'@'%s' IDENTIFIED BY '%s';\n" "$U" "$H" "$P" | sql || ROTO="CREATE USER"
  elif ! ingreso_exacto; then printf "ALTER USER '%s'@'%s' IDENTIFIED BY '%s';\n" "$U" "$H" "$P" | sql || ROTO="ALTER USER"; fi
  for s in "${CONCEDER[@]}" "${RETIRAR[@]}"; do [ -z "$ROTO" ] || break; printf '%s\n' "$s" | sql || ROTO="$s"; done
  if [ -n "${C99_FALLA_SIMULADA:-}" ] && [ -z "$ROTO" ]; then ROTO="falla simulada (C99_FALLA_SIMULADA)"; fi   # solo para probar la restauración
  leer_estado
  if [ -z "$ROTO" ] && ! estado_exacto; then ROTO="los permisos registrados no quedaron exactamente como el plan"; fi
  if [ -z "$ROTO" ]; then verificar_efectivos; [ "$FALLAS" -eq 0 ] || ROTO="la verificación de privilegios efectivos ($FALLAS falla(s))"; fi
  if [ -n "$ROTO" ]; then
    echo "ERROR en: $ROTO. Restaurando el estado anterior desde $DIR…"
    if restaurar "$DIR"; then fallar "se restauró el estado anterior (comprobado). No quedó ningún cambio."; fi
    fallar "LA RESTAURACIÓN NO COINCIDE con el respaldo. Revise $DIR (contiene el estado anterior en SQL)."
  fi
  trap - INT TERM
  titulo "Listo"
  if [ "${#PENDIENTES[@]}" -gt 0 ]; then echo "  Quedan PENDIENTES (${PENDIENTES[*]}): repita «aplicar» después de cargues:instalar-99."; fi
  echo "  Siguiente (como alpz-pruebas): php8.3 artisan optimize:clear && php8.3 artisan cargues:proteccion-validar"
  ;;
revertir)
  if [ -z "${2:-}" ] && [ ! -r "$RESP/ESTADO_ORIGINAL" ]; then fallar "no hay respaldo: este script nunca modificó la cuenta («aplicar» no se ha ejecutado)."; fi
  OBJ="${2:-$(cat "$RESP/ESTADO_ORIGINAL")}"
  case "$OBJ" in "$RESP"/*) ;; *) fallar "el respaldo debe estar dentro de $RESP.";; esac
  [ -r "$OBJ/existia" ] && [ -r "$OBJ/estado.txt" ] || fallar "$OBJ no es un respaldo válido."
  titulo "Revertir a $OBJ"
  if [ "$(cat "$OBJ/existia")" = no ]; then echo "  La cuenta NO existía en ese momento: se ELIMINA '$U'@'$H' (VALIDAR vuelve a bloquearse; no se toca ningún dato)."
  else echo "  La cuenta YA existía: se restauran su contraseña (hash guardado) y sus permisos de ese momento."; fi
  confirmar REVERTIR
  ACTUAL="$(respaldar antes-de-revertir)"
  echo "  Respaldo del estado actual (para deshacer la reversión): $ACTUAL"
  if restaurar "$OBJ"; then echo "  Revertido y comprobado contra el respaldo."; exit 0; fi
  echo "  La reversión NO coincide; volviendo al estado previo…"
  if restaurar "$ACTUAL"; then fallar "se volvió al estado previo a «revertir»."; fi
  fallar "revise $ACTUAL y $OBJ."
  ;;
esac
unset P
