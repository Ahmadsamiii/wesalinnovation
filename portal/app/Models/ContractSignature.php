<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable(['contract_id', 'party', 'user_id', 'name', 'title', 'entity', 'strokes', 'ip_address', 'user_agent', 'document_hash', 'signed_at'])]
#[Hidden(['strokes', 'ip_address', 'user_agent'])]
class ContractSignature extends Model
{
    public $timestamps = false;

    /** التوقيع يُكتب ولا يُعدَّل ولا يُحذف. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Contract signatures cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Contract signatures cannot be deleted.'));
    }

    /** رسم التوقيع مشفّر: نسخة من قاعدة البيانات لا تكفي لتقليده. */
    protected function casts(): array
    {
        return ['strokes' => 'encrypted:array', 'signed_at' => 'datetime'];
    }
}
