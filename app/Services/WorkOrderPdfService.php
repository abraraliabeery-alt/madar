<?php

namespace App\Services;

use App\Models\WorkOrder;
use App\Support\ChromePdf;
use Illuminate\Http\Response;

class WorkOrderPdfService
{
    public function download(WorkOrder $order): Response
    {
        $order->load(['items', 'productions.item', 'productions.user', 'project.translations', 'reProject', 'assignee', 'sample', 'facility']);
        $materials = app(WorkOrderService::class)->materials($order);

        $html = view('facility.workorders.pdf', [
            'order' => $order,
            'facility' => $order->facility,
            'customization' => $order->facility->customization,
            'materials' => $materials,
        ])->render();

        $letterhead = \App\Support\FacilityLetterhead::for($order->facility);

        $binary = ChromePdf::fromHtml($html)
            ->windowSize(1280, 960)
            ->setOption('displayHeaderFooter', true)
            ->setOption('headerTemplate', $letterhead->headerHtml(__('أمر عمل') . ' — ' . $order->number))
            ->setOption('footerTemplate', $letterhead->footerHtml())
            ->format('A4')
            ->margins(30, 12, 18, 12)
            ->pdf();

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="work-order-'.$order->number.'.pdf"',
        ]);
    }
}
