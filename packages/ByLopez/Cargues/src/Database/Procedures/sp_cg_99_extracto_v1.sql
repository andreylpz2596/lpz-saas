-- =====================================================================================================================
-- sp_cg_99_extracto_v1 — Tipo de cargue «99 Envíos — Extracto de cartera» (versión 1). Cargues doc 21 §4.
--
-- Contrato del motor (07 §8): firma fija, lee SOLO su carga (cg_carga_id = p_carga_id) de `bylopez_cgi_99_extracto`, modelo «motor»,
-- SIN COMMIT/ROLLBACK/DDL, SQL SECURITY INVOKER.
--
-- ESTE PROCEDIMIENTO SOLO CLASIFICA con los campos DERIVADOS que calculó la extensión al preparar (Logística › Fuentes99: importes en
-- centavos, fechas, huella de identidad, plan). La escritura la hace la EXTENSIÓN, una transacción por fila, idempotente. Nunca crea
-- pagos, movimientos de cuenta ni ajustes.
--   R1 fila bloqueada en el análisis ............................... rechazada (código y mensaje del análisis)   [VALIDAR y EJECUTAR]
--   R2 fila sin análisis (defensa) ................................. rechazada / SIN_ANALISIS                       [VALIDAR y EJECUTAR]
--   R3 ya registrada sin cambios (archivo repetido o superpuesto) .. sin_cambio / YA_REGISTRADO                      [solo EJECUTAR]
--   R4 el resto queda PLANEADO (cg_detalle = plan); la extensión aplica y marca.                                    [solo EJECUTAR]
-- Acción única: 'registrar_movimientos'.
-- =====================================================================================================================
DROP PROCEDURE IF EXISTS sp_cg_99_extracto_v1;
DELIMITER $$
CREATE PROCEDURE sp_cg_99_extracto_v1(
    IN  p_carga_id  BIGINT,
    IN  p_accion    VARCHAR(40),
    IN  p_modo      VARCHAR(10),
    OUT p_resultado VARCHAR(10),
    OUT p_mensaje   VARCHAR(500)
)
SQL SECURITY INVOKER
BEGIN
    DECLARE v_rechazadas INT DEFAULT 0;
    DECLARE v_planeadas INT DEFAULT 0;

    SET p_resultado = 'OK';
    SET p_mensaje = NULL;

    IF p_accion NOT IN ('registrar_movimientos') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Acción no soportada por sp_cg_99_extracto_v1';
    END IF;

    IF p_modo NOT IN ('VALIDAR', 'EJECUTAR') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Modo no soportado';
    END IF;

    -- R1 · fila bloqueada
    UPDATE bylopez_cgi_99_extracto i
       SET i.cg_estado = 'rechazada', i.cg_codigo = i.bloqueo_codigo, i.cg_mensaje = i.bloqueo_mensaje,
           i.cg_procesado_en = IF(p_modo = 'EJECUTAR', NOW(), NULL)
     WHERE i.cg_carga_id = p_carga_id AND i.cg_estado IS NULL AND i.bloqueo_codigo IS NOT NULL;

    -- R2 · defensa: sin plan del análisis no se aplica nada
    UPDATE bylopez_cgi_99_extracto i
       SET i.cg_estado = 'rechazada', i.cg_codigo = 'SIN_ANALISIS',
           i.cg_mensaje = 'La fila no tiene el análisis (prepare la carga de nuevo). No se registró nada.',
           i.cg_procesado_en = IF(p_modo = 'EJECUTAR', NOW(), NULL)
     WHERE i.cg_carga_id = p_carga_id AND i.cg_estado IS NULL AND i.fila_plan IS NULL;

    -- R3 · ya registrada sin cambios
    UPDATE bylopez_cgi_99_extracto i
       SET i.cg_estado = 'sin_cambio', i.cg_codigo = 'YA_REGISTRADO', i.cg_detalle = 'sin_cambio',
           i.cg_mensaje = 'Ya estaba registrado con los mismos datos (archivo repetido o superpuesto). No se duplicó.',
           i.cg_procesado_en = NOW()
     WHERE p_modo = 'EJECUTAR' AND i.cg_carga_id = p_carga_id AND i.cg_estado IS NULL AND i.fila_plan = 'sin_cambio';

    SELECT COUNT(*) INTO v_rechazadas FROM bylopez_cgi_99_extracto WHERE cg_carga_id = p_carga_id AND cg_estado = 'rechazada';

    IF p_modo = 'EJECUTAR' THEN
        -- R4 · plan para la extensión (sin marca final)
        UPDATE bylopez_cgi_99_extracto i
           SET i.cg_detalle = i.fila_plan
         WHERE i.cg_carga_id = p_carga_id AND i.cg_estado IS NULL;
        SET v_planeadas = ROW_COUNT();
        SET p_mensaje = CONCAT(v_planeadas, ' fila(s) planeada(s) para registrar');
    END IF;

    IF v_rechazadas > 0 THEN SET p_resultado = 'PARCIAL'; END IF;
END$$
DELIMITER ;
