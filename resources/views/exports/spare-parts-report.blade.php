@php
    $firstDataRow = 4;
    $lastDataRow = $firstDataRow + $parts->count() - 1;
    $hasRows = $parts->isNotEmpty();

    $sum = static function (string $column) use ($firstDataRow, $lastDataRow, $hasRows): string {
        return $hasRows
            ? "=SUM({$column}{$firstDataRow}:{$column}{$lastDataRow})"
            : '=0';
    };

    $totalRow = $hasRows
        ? $lastDataRow + 1
        : $firstDataRow;
@endphp

<table>
    <thead>
        <tr>
            <th colspan="7" style="
                    background-color: #1f4e78;
                    color: white;
                    font-size: 14pt;
                    font-weight: bold;
                    text-align: center;
                    border: 1px solid black;
                ">
                Сравнение стоимости запасных частей
            </th>
        </tr>

        <tr>
            <th style="
                width: 190px;
                border: 1px solid black;
                font-size: 11pt;
                text-align: left;
                font-weight: normal;
            ">
                Каталожный номер детали
            </th>

            <th style="
                width: 260px;
                border: 1px solid black;
                font-size: 11pt;
                text-align: left;
                font-weight: normal;
            ">
                Название детали
            </th>

            <th style="
                width: 150px;
                border: 1px solid black;
                font-size: 11pt;
                text-align: center;
                font-weight: normal;
            ">
                Прайс РСА<br>
                актуальный на дату ДТП
            </th>

            <th style="
                width: 180px;
                border: 1px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: center;
                background-color: #f4b183;
            ">
                Среднерыночная<br>
                стоимость детали
            </th>

            <th style="
                width: 170px;
                border: 1px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: center;
                background-color: #70ad47;
            ">
                Цена СТОА<br>
                новый оригинал
            </th>

            <th style="
                width: 180px;
                border: 1px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: center;
                background-color: #5b9bd5;
            ">
                Выбранная цена СТОА
            </th>

            <th style="
                width: 150px;
                border: 1px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: center;
                background-color: #ffff00;
            ">
                Вариант МРК
            </th>
        </tr>

        <tr>
            <th colspan="7" style="
                    border: 1px solid black;
                    font-size: 10pt;
                    text-align: left;
                    font-weight: normal;
                ">
                Заполняется СТОА. Цвет выбранной цены соответствует
                применяемому варианту запасной части.
            </th>
        </tr>
    </thead>

    <tbody>
        @foreach ($parts as $part)
            @php
                $rowNumber = $firstDataRow + $loop->index;
            @endphp

            <tr>
                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                        ">
                    {{ $part['part_number'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                        ">
                    {{ $part['name'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                            text-align: right;
                        ">
                    {{ $part['price_ic_full'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                            text-align: right;
                            background-color: #f4b183;
                        ">
                    {{ $part['price_market'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                            text-align: right;
                            background-color: #70ad47;
                        ">
                    {{ $part['price_original'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                            text-align: right;
                            background-color: {{ $part['selected_color'] }};
                        ">
                    {{ $part['price_selected'] }}
                </td>

                <td style="
                            border: 1px solid black;
                            font-size: 11pt;
                            text-align: center;
                            background-color: {{ $part['selected_color'] }};
                        ">
                    {{ $part['selected_type'] }}
                </td>
            </tr>
        @endforeach

        <tr>
            <td colspan="2" style="
                    border: 3px solid black;
                    font-size: 11pt;
                    font-weight: bold;
                    text-align: center;
                ">
                Итого
            </td>

            <td style="
                border: 3px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: right;
            ">
                {!! $sum('C') !!}
            </td>

            <td style="
                border: 3px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: right;
                background-color: #f4b183;
            ">
                {!! $sum('D') !!}
            </td>

            <td style="
                border: 3px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: right;
                background-color: #70ad47;
            ">
                {!! $sum('E') !!}
            </td>

            <td style="
                border: 3px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: right;
                background-color: #5b9bd5;
            ">
                {!! $sum('F') !!}
            </td>

            <td style="
                border: 3px solid black;
                font-size: 11pt;
                font-weight: bold;
                text-align: center;
                background-color: #ffff00;
            ">
                —
            </td>
        </tr>

        <tr>
            <td colspan="7" style="
                    border: 0;
                    height: 18px;
                ">
            </td>
        </tr>

        <tr>
            <td colspan="4" style="
                    border: 3px solid black;
                    font-size: 13pt;
                    font-weight: bold;
                    text-align: center;
                ">
                Необходимая доплата относительно прайса РСА
            </td>

            <td colspan="2" style="
                    border: 3px solid black;
                    font-size: 12pt;
                    font-weight: bold;
                    text-align: center;
                ">
                Руб.
            </td>

            <td style="
                border: 3px solid black;
                font-size: 12pt;
                font-weight: bold;
                text-align: center;
            ">
                %
            </td>
        </tr>

        <tr>
            <td colspan="4" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #f4b183;
                ">
                По среднему рынку
            </td>

            <td colspan="2" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #f4b183;
                ">
                =D{{ $totalRow }}-C{{ $totalRow }}
            </td>

            <td style="
                border: 3px solid black;
                font-weight: bold;
                text-align: right;
                background-color: #f4b183;
            ">
                =IFERROR((D{{ $totalRow }}/C{{ $totalRow }})*100,0)
            </td>
        </tr>

        <tr>
            <td colspan="4" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #5b9bd5;
                ">
                При ремонте аналоговыми деталями
                или комбинированным способом
            </td>

            <td colspan="2" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #5b9bd5;
                ">
                =F{{ $totalRow }}-C{{ $totalRow }}
            </td>

            <td style="
                border: 3px solid black;
                font-weight: bold;
                text-align: right;
                background-color: #5b9bd5;
            ">
                =IFERROR((F{{ $totalRow }}/C{{ $totalRow }})*100,0)
            </td>
        </tr>

        <tr>
            <td colspan="4" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #70ad47;
                ">
                При ремонте новыми оригинальными деталями
                или по прайсу СТОА
            </td>

            <td colspan="2" style="
                    border: 3px solid black;
                    font-weight: bold;
                    text-align: right;
                    background-color: #70ad47;
                ">
                =E{{ $totalRow }}-C{{ $totalRow }}
            </td>

            <td style="
                border: 3px solid black;
                font-weight: bold;
                text-align: right;
                background-color: #70ad47;
            ">
                =IFERROR((E{{ $totalRow }}/C{{ $totalRow }})*100,0)
            </td>
        </tr>

        <tr>
            <td colspan="4" style="
                    border: 3px solid black;
                    height: 180px;
                    vertical-align: top;
                    font-weight: bold;
                ">
                Примечание СТОА:
            </td>

            <td colspan="3" style="
                    border: 3px solid black;
                    height: 180px;
                    vertical-align: top;
                    font-weight: bold;
                ">
                Заключение куратора:
            </td>
        </tr>
    </tbody>
</table>