<?php
/**
 * CONFIGURACIÓN DEL PROTOTIPO FÍSICO
 * 
 * Cambia MODO_PROTOTIPO a false cuando pases a producción
 * con camas de tamaño real.
 */

define('MODO_PROTOTIPO', true);

const PROTO_TAMANO_M2          = 0.1564;
const PROTO_CANTIDAD_LOMBRICES = 230;

const LOMBRICES_POR_M2_ESTANDAR = 2000;  
const RACION_KG_POR_2000_LOMBRICES = 1.0; 
const LIXIVIADO_L_POR_M2 = 0.2;         