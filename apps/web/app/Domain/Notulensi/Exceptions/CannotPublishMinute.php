<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * Notula tidak dapat diterbitkan (UC-09): belum lengkap ditandatangani, sudah
 * ditarik, atau data PDF tidak sesuai kontrak `notula_pdf_data`.
 */
final class CannotPublishMinute extends RuntimeException {}
