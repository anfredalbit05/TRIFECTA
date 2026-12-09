<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">

<style>
@page {
    margin:0;
}

body{
    margin:0;
    font-family: DejaVu Sans;
}

.page{
    position:relative;
    width:816px;
    height:1056px;
}

.bg{
    position:absolute;
    top:0;
    left:0;
    width:816px;
    height:1056px;
}

.field{
    position:absolute;
    font-size:9px;
    font-style: normal;
}

</style>

</head>
<body>

<div class="page">

    <!-- Background -->
    <img
        class="bg"
        src="{{ public_path('images/certificate/policy.jpg') }}">

    <!-- PRIMARY OWNER -->

    <div class="field" style="left:147px;top:150px;">
        {{ strtoupper($user->lastname) }}
    </div>

    <div class="field" style="left:147px;top:162px;">
        {{ strtoupper($user->middlename) }}
    </div>

    <div class="field" style="left:137px;top:174px;">
        {{ strtoupper($user->firstname) }}
    </div>

    <div class="field" style="left:128px;top:185px;">
        {{ \Carbon\Carbon::parse($user->birthdate)->format('M d, Y') }}
    </div>

@php
    $address = strtoupper(trim($user->address ?? ''));
@endphp

<div
    class="field"
    style="
        left:115px;
        top:196px;
        width:350px;
        height:13px;
        display:block;
        box-sizing:border-box;
        font-size:8px;
        line-height:13px;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:clip;
    "
>
    {{ $address }}
</div>

        <!-- Effective Date -->
    <div class="field" style="left:161px;top:210px;">
        {{ $policy_effectivity_date
    ? \Carbon\Carbon::parse($policy_effectivity_date)->format('M d, Y')
    : ''
}}
    </div>

    <!-- Expiry Date -->
    <div class="field" style="left:144px;top:221px;">
        {{ $policy_expiration_date
    ? \Carbon\Carbon::parse($policy_expiration_date)->format('M d, Y')
    : ''
}}
    </div>

    <!-- Policy Number -->
    <div class="field" style="left:193px;top:239px;">
        {{ $policyNumber }}
    </div>


    <!-- BENEFICIARY #1 -->

    <div class="field" style="left:465px;top:153px;">
        {{ $beneficiaries[0]->fullname ?? '' }}
    </div>

    <div class="field" style="left:551px;top:165px;">
        {{ isset($beneficiaries[0])
            ? \Carbon\Carbon::parse($beneficiaries[0]->birthdate)->format('M d, Y')
            : '' }}
    </div>


     <!-- BENEFICIARY #2 -->

    <div class="field" style="left:465px;top:181px;">
        {{ $beneficiaries[1]->fullname ?? '' }}
    </div>

    <div class="field" style="left:551px;top:195px;">
        {{ isset($beneficiaries[1])
            ? \Carbon\Carbon::parse($beneficiaries[1]->birthdate)->format('M d, Y')
            : '' }}
    </div>

        <!-- BENEFICIARY #3 -->

    <div class="field" style="left:465px;top:211px;">
        {{ $beneficiaries[2]->fullname ?? '' }}
    </div>

    <div class="field" style="left:551px;top:225px;">
        {{ isset($beneficiaries[2])
            ? \Carbon\Carbon::parse($beneficiaries[2]->birthdate)->format('M d, Y')
            : '' }}
    </div>

</div>

</body>
</html>
