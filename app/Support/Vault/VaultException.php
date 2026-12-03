<?php

namespace App\Support\Vault;

use RuntimeException;

/** Something went wrong in the vault. Its message names rows and key versions, never a secret. */
class VaultException extends RuntimeException {}
