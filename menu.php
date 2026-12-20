<?php
/**
 * ProgrammePlus — Mise en page avancée et PDF du programme de compétition.
 * Entrée dans le menu « Modules » d'Ianseo.
 */
if (!empty($on)) {
    $ret['MODS'][] = MENU_DIVIDER;
    $ret['MODS'][] = 'Programme amélioré (PDF)|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(dirname(__FILE__)) . '/index.php';
}
