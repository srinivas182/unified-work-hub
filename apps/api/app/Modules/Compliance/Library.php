<?php

declare(strict_types=1);

namespace App\Modules\Compliance;

/**
 * Ready-made checks to start from (Sprint 44A). Packs name them by key
 * (ADR-0008): a restaurant starts with the fridge temperatures, a factory
 * with machine guards. Every company can change them after.
 */
final class Library
{
    /** @var array<string, array{name: string, place: string|null, every: string, why: string, items: list<array<string, mixed>>}> */
    public const CHECKS = [
        'fire-equipment' => ['name' => 'Fire equipment', 'place' => null, 'every' => 'month', 'why' => 'Extinguishers, hoses and exits ready (OHS Act, fire by-laws).', 'items' => [
            ['key' => 'extinguishers', 'label' => 'Extinguishers in place, sealed and in date', 'type' => 'yes_no'],
            ['key' => 'gauges', 'label' => 'Pressure gauges in the green', 'type' => 'yes_no'],
            ['key' => 'hose_reels', 'label' => 'Hose reels not blocked', 'type' => 'yes_no'],
            ['key' => 'exits', 'label' => 'Emergency exits clear and signs lit', 'type' => 'yes_no', 'photo' => true],
        ]],
        'first-aid' => ['name' => 'First aid box', 'place' => null, 'every' => 'month', 'why' => 'Stocked as the OHS Act’s General Safety Regulations ask.', 'items' => [
            ['key' => 'stocked', 'label' => 'Box fully stocked, nothing out of date', 'type' => 'yes_no'],
            ['key' => 'first_aider', 'label' => 'A trained first aider on duty this week', 'type' => 'yes_no'],
        ]],
        'fridge-temps' => ['name' => 'Fridge and freezer temperatures', 'place' => 'Kitchen', 'every' => 'day', 'why' => 'Cold food kept cold (R638 food hygiene regulations).', 'items' => [
            ['key' => 'fridge', 'label' => 'Fridge temperature', 'type' => 'number', 'min' => 0, 'max' => 5, 'unit' => '°C'],
            ['key' => 'freezer', 'label' => 'Freezer temperature', 'type' => 'number', 'min' => -25, 'max' => -18, 'unit' => '°C'],
            ['key' => 'seals', 'label' => 'Door seals clean and closing', 'type' => 'yes_no'],
        ]],
        'kitchen-clean' => ['name' => 'Kitchen closing clean', 'place' => 'Kitchen', 'every' => 'day', 'why' => 'Surfaces, floors and waste done before closing.', 'items' => [
            ['key' => 'surfaces', 'label' => 'Prep surfaces cleaned and sanitised', 'type' => 'yes_no'],
            ['key' => 'floors', 'label' => 'Floors swept and mopped', 'type' => 'yes_no'],
            ['key' => 'waste', 'label' => 'Bins emptied, lids on', 'type' => 'yes_no'],
            ['key' => 'pests', 'label' => 'No sign of pests', 'type' => 'yes_no'],
        ]],
        'store-opening' => ['name' => 'Store opening', 'place' => 'Shop floor', 'every' => 'day', 'why' => 'Safe, clean and ready before the doors open.', 'items' => [
            ['key' => 'floor', 'label' => 'Floor dry, no trip hazards', 'type' => 'yes_no'],
            ['key' => 'alarm', 'label' => 'Alarm and cameras working', 'type' => 'yes_no'],
            ['key' => 'prices', 'label' => 'Prices shown on everything on display', 'type' => 'yes_no'],
            ['key' => 'float', 'label' => 'Till float counted', 'type' => 'number', 'min' => 0, 'unit' => 'R'],
        ]],
        'cold-chain' => ['name' => 'Medicine fridge (cold chain)', 'place' => 'Dispensary', 'every' => 'day', 'why' => 'Vaccines and medicines kept between 2 and 8 °C.', 'items' => [
            ['key' => 'temp_now', 'label' => 'Temperature now', 'type' => 'number', 'min' => 2, 'max' => 8, 'unit' => '°C'],
            ['key' => 'temp_max', 'label' => 'Highest since last check', 'type' => 'number', 'min' => 2, 'max' => 8, 'unit' => '°C'],
        ]],
        'infection-control' => ['name' => 'Infection control', 'place' => 'Rooms', 'every' => 'week', 'why' => 'Rooms, sharps and waste handled safely.', 'items' => [
            ['key' => 'sharps', 'label' => 'Sharps containers below the fill line', 'type' => 'yes_no'],
            ['key' => 'waste', 'label' => 'Medical waste collected and logged', 'type' => 'yes_no'],
            ['key' => 'hand', 'label' => 'Hand-wash stations stocked', 'type' => 'yes_no'],
        ]],
        'school-safety' => ['name' => 'School grounds safety', 'place' => 'Grounds', 'every' => 'week', 'why' => 'A safe school for learners (SASA safety regulations).', 'items' => [
            ['key' => 'gates', 'label' => 'Gates and fences secure', 'type' => 'yes_no', 'photo' => true],
            ['key' => 'playground', 'label' => 'Playground equipment safe', 'type' => 'yes_no'],
            ['key' => 'toilets', 'label' => 'Toilets clean and working', 'type' => 'yes_no'],
            ['key' => 'register', 'label' => 'Visitor register in use at the gate', 'type' => 'yes_no'],
        ]],
        'machine-guards' => ['name' => 'Machine guards and lock-out', 'place' => 'Factory floor', 'every' => 'week', 'why' => 'Guards in place and lock-out working (Driven Machinery Regulations).', 'items' => [
            ['key' => 'guards', 'label' => 'All guards fitted', 'type' => 'yes_no', 'photo' => true],
            ['key' => 'estops', 'label' => 'Emergency stops tested and working', 'type' => 'yes_no'],
            ['key' => 'lockout', 'label' => 'Lock-out locks and tags available', 'type' => 'yes_no'],
            ['key' => 'ppe', 'label' => 'Everyone wearing the right PPE', 'type' => 'yes_no'],
        ]],
        'forklift' => ['name' => 'Forklift pre-use check', 'place' => 'Warehouse', 'every' => 'day', 'why' => 'Checked before each shift (Lifting Machinery regulations).', 'items' => [
            ['key' => 'brakes', 'label' => 'Brakes and horn working', 'type' => 'yes_no'],
            ['key' => 'forks', 'label' => 'Forks and chains not damaged', 'type' => 'yes_no'],
            ['key' => 'leaks', 'label' => 'No oil or hydraulic leaks', 'type' => 'yes_no'],
            ['key' => 'hours', 'label' => 'Hour meter reading', 'type' => 'number', 'min' => 0, 'unit' => 'h'],
        ]],
        'guard-patrol' => ['name' => 'Guard patrol', 'place' => 'Site', 'every' => 'day', 'why' => 'Each shift’s patrol done and the site secure (PSIRA code of conduct).', 'items' => [
            ['key' => 'perimeter', 'label' => 'Perimeter and fences checked', 'type' => 'yes_no', 'photo' => true],
            ['key' => 'gates', 'label' => 'Gates and doors locked', 'type' => 'yes_no'],
            ['key' => 'lights', 'label' => 'Security lights working', 'type' => 'yes_no'],
            ['key' => 'ob', 'label' => 'Occurrence book written up', 'type' => 'yes_no'],
            ['key' => 'notes', 'label' => 'Anything seen', 'type' => 'text'],
        ]],
        'cleaning-round' => ['name' => 'Cleaning round', 'place' => 'Building', 'every' => 'day', 'why' => 'Washrooms, floors and bins done to the client’s standard.', 'items' => [
            ['key' => 'washrooms', 'label' => 'Washrooms cleaned and stocked', 'type' => 'yes_no'],
            ['key' => 'floors', 'label' => 'Floors cleaned, wet-floor signs used', 'type' => 'yes_no'],
            ['key' => 'bins', 'label' => 'Bins emptied', 'type' => 'yes_no'],
            ['key' => 'chemicals', 'label' => 'Chemicals stored and labelled', 'type' => 'yes_no'],
        ]],
        'chemical-store' => ['name' => 'Chemical and pesticide store', 'place' => 'Store', 'every' => 'month', 'why' => 'Hazardous chemicals stored safely (Hazardous Chemical Agents Regulations).', 'items' => [
            ['key' => 'locked', 'label' => 'Store locked and ventilated', 'type' => 'yes_no'],
            ['key' => 'labels', 'label' => 'Every container labelled, safety data sheets on file', 'type' => 'yes_no'],
            ['key' => 'spill', 'label' => 'Spill kit and eye wash ready', 'type' => 'yes_no'],
            ['key' => 'ppe', 'label' => 'Gloves, masks and overalls available', 'type' => 'yes_no'],
        ]],
        'heights-and-electrical' => ['name' => 'Working at heights and electrical (before each install)', 'place' => 'Site', 'every' => 'day', 'why' => 'Fall protection and safe isolation (Construction Regulations, SANS 10142).', 'items' => [
            ['key' => 'harness', 'label' => 'Harnesses and anchor points checked', 'type' => 'yes_no', 'photo' => true],
            ['key' => 'ladders', 'label' => 'Ladders and scaffolding sound', 'type' => 'yes_no'],
            ['key' => 'isolated', 'label' => 'DC and AC isolated and tested dead', 'type' => 'yes_no'],
            ['key' => 'weather', 'label' => 'Safe weather to work on the roof', 'type' => 'yes_no'],
        ]],
        'warehouse-safety' => ['name' => 'Warehouse safety', 'place' => 'Warehouse', 'every' => 'week', 'why' => 'Racking, aisles and loading bays safe.', 'items' => [
            ['key' => 'racking', 'label' => 'Racking not damaged, loads within limits', 'type' => 'yes_no', 'photo' => true],
            ['key' => 'aisles', 'label' => 'Aisles and fire exits clear', 'type' => 'yes_no'],
            ['key' => 'bays', 'label' => 'Loading bay doors and dock levellers working', 'type' => 'yes_no'],
        ]],
        'ohs-walk' => ['name' => 'Health and safety walk-through', 'place' => null, 'every' => 'month', 'why' => 'The OHS rep’s monthly look around.', 'items' => [
            ['key' => 'housekeeping', 'label' => 'Walkways and storage tidy', 'type' => 'yes_no'],
            ['key' => 'electrical', 'label' => 'No damaged plugs, cords or boards', 'type' => 'yes_no'],
            ['key' => 'signage', 'label' => 'Safety signs in place', 'type' => 'yes_no'],
            ['key' => 'notes', 'label' => 'Anything else seen', 'type' => 'text'],
        ]],
    ];

    /** Kinds of certificate, with what they're for. */
    public const CERTIFICATE_KINDS = [
        'electrical_coc' => 'Electrical certificate of compliance',
        'gas_coc' => 'Gas certificate of conformity',
        'fire' => 'Fire certificate or equipment service',
        'health' => 'Certificate of acceptability (food premises)',
        'liquor' => 'Liquor licence',
        'business' => 'Business licence or trading permit',
        'bbbee' => 'B-BBEE certificate or affidavit',
        'tax' => 'SARS tax compliance status',
        'coida' => 'COIDA letter of good standing',
        'insurance' => 'Insurance policy',
        'professional' => 'Professional registration (HPCSA, SACE and others)',
        'psira' => 'PSIRA registration',
        'electrical_wireman' => 'Electrician’s licence (wireman’s) or PV GreenCard',
        'other' => 'Other',
    ];
}
