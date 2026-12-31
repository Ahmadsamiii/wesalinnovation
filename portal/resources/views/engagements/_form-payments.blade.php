<section class="panel" aria-labelledby="deliverables-title">
    <x-panel-head icon="box" id="deliverables-title" :title="$t('deliverables')" />
    @include('engagements._rows', ['table' => 'deliverables', 'title' => $t('outputs'), 'about' => $t('outputs_about')])
    @include('engagements._rows', ['table' => 'payments', 'title' => $t('payments'), 'about' => $t('payments_about')])
</section>
