<?php

namespace Bale\Samvada\Contracts;

use Bale\Samvada\Support\ContactContext;

/**
 * Kemampuan aksi panel konteks, dipisah dari ContextProvider agar sumber
 * yang hanya-baca tidak perlu mengimplementasikannya.
 */
interface ContextActions
{
    /** Jalankan aksi domain; kembalikan konteks terbaru, atau null bila data hilang. */
    public function perform(string $id, string $action): ?ContactContext;
}
