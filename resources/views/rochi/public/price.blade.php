@if ($offering->show_price && $offering->price > 0)
    {{ \App\Utilities\Currency\CurrencyConverter::formatCentsToMoney($offering->price, $currency) }}{{ $offering->unit ? ' per ' . $offering->unit : '' }}
@else
    Harga sesuai permintaan
@endif
