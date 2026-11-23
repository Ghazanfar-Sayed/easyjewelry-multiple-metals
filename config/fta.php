<?php

/*
 * FTA Tax Accounting Software identity (App\Support\SoftwareIdentity).
 *
 * The FTA Audit File carries "ProductVersion" (software name and version) and the VAT return file
 * carries credentials: the vendor's FTA registration number (given at certification), the vendor
 * name, the software name, its version and the taxpayer TRN. The version is read from the VERSION
 * file at the project root, so it changes with the code, not with each install's .env.
 */
return [

    // The software vendor (the firm that owns Easy Jewelry), as it appears on the FTA register.
    'vendor_name' => env('FTA_VENDOR_NAME', ''),

    // Number the FTA assigns to the vendor at certification; blank until then.
    'vendor_registration_number' => env('FTA_VENDOR_REGISTRATION_NUMBER', ''),

    'software_name' => 'Easy Jewelry',

    // FTA Audit File layout version (Requirements Document, Appendix 5).
    'faf_version' => 'FAFv1.0.0',

];
