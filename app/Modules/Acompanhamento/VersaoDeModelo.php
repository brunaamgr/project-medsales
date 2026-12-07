<?php

namespace App\Modules\Acompanhamento;

use App\Modules\Operacao\Legado\AcaoRecusada;
use Illuminate\Database\Eloquent\Model;

/**
 * Regra das versões de modelo (anamnese, tipo de consulta e formulário da paciente), que no
 * legado era a trava nutri_modelo_versoes_trava do banco: versão publicada não muda mais nem sai
 * sozinha, e a data de publicação é posta na hora de publicar.
 *
 * @mixin Model
 */
trait VersaoDeModelo
{
    public const MSG_JA_PUBLICADA = 'Esta versão já foi publicada e não muda mais. Recarregue a página para abrir um rascunho novo.';

    protected static function bootVersaoDeModelo(): void
    {
        static::updating(function (Model $versao): void {
            if ($versao->getOriginal('rascunho') === false || $versao->getOriginal('rascunho') === 0) {
                throw new AcaoRecusada(self::MSG_JA_PUBLICADA);
            }
            if ($versao->getAttribute('rascunho') === false && $versao->getAttribute('publicada_em') === null) {
                $versao->setAttribute('publicada_em', now());
            }
        });
    }
}
