<?php

namespace App\Exceptions;

use DomainException;

/**
 * Relevé bancaire que l'on ne sait pas lire (colonnes introuvables, date ou montant invalide).
 */
class ReleveIllisible extends DomainException {}
