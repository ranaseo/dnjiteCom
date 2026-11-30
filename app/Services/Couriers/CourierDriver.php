<?php
declare(strict_types=1);

namespace App\Services\Couriers;

interface CourierDriver
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /**
     * একসাথে অনেক অর্ডার বুক করে।
     * @param array<int,array<string,mixed>> $orders orders টেবিলের সারি (items সহ)
     * @return array<int,array{ok:bool,consignment_id?:string,tracking_code?:?string,courier_status?:?string,charge?:float,error?:string}> order_id অনুযায়ী
     */
    public function book(array $orders): array;

    /**
     * একটা পার্সেলের বর্তমান অবস্থা।
     * @return array{ok:bool,courier_status?:?string,status?:string,cod_collected?:?float,charge?:?float,error?:string}
     */
    public function status(array $shipment): array;

    /**
     * ফোন নম্বরের ডেলিভারি ইতিহাস (ফ্রড চেক)।
     * @return array{ok:bool,delivered?:int,cancelled?:int,total?:int,extra?:array,error?:string}
     */
    public function customerHistory(string $phone): array;

    public function trackingUrl(array $shipment): ?string;
}
