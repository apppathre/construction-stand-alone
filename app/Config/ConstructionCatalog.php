<?php

namespace Config;

/**
 * Default units, GST, HSN, groups and optional construction material packs.
 * Material packs are NEVER auto-seeded — user chooses via Seed Catalog.
 */
class ConstructionCatalog
{
    /** @return list<array{code:string,name:string,symbol:string}> */
    public static function units(): array
    {
        return [
            ['code' => 'NOS', 'name' => 'Numbers', 'symbol' => 'Nos'],
            ['code' => 'PCS', 'name' => 'Pieces', 'symbol' => 'Pcs'],
            ['code' => 'BAG', 'name' => 'Bag', 'symbol' => 'Bag'],
            ['code' => 'KG', 'name' => 'Kilogram', 'symbol' => 'Kg'],
            ['code' => 'QTL', 'name' => 'Quintal', 'symbol' => 'Qtl'],
            ['code' => 'MT', 'name' => 'Metric Ton', 'symbol' => 'MT'],
            ['code' => 'LTR', 'name' => 'Litre', 'symbol' => 'L'],
            ['code' => 'CUM', 'name' => 'Cubic Metre', 'symbol' => 'm³'],
            ['code' => 'SQM', 'name' => 'Square Metre', 'symbol' => 'm²'],
            ['code' => 'CFT', 'name' => 'Cubic Feet', 'symbol' => 'Cft'],
            ['code' => 'RMT', 'name' => 'Running Metre', 'symbol' => 'Rm'],
            ['code' => 'FT', 'name' => 'Feet', 'symbol' => 'Ft'],
            ['code' => 'BOX', 'name' => 'Box', 'symbol' => 'Box'],
            ['code' => 'BDL', 'name' => 'Bundle', 'symbol' => 'Bdl'],
            ['code' => 'SET', 'name' => 'Set', 'symbol' => 'Set'],
            ['code' => 'ROLL', 'name' => 'Roll', 'symbol' => 'Roll'],
            ['code' => 'PKT', 'name' => 'Packet', 'symbol' => 'Pkt'],
        ];
    }

    /** @return list<array{code:string,name:string,rate:float}> */
    public static function taxSlabs(): array
    {
        return [
            ['code' => 'GST_0', 'name' => 'GST 0%', 'rate' => 0],
            ['code' => 'GST_5', 'name' => 'GST 5%', 'rate' => 5],
            ['code' => 'GST_12', 'name' => 'GST 12%', 'rate' => 12],
            ['code' => 'GST_18', 'name' => 'GST 18%', 'rate' => 18],
            ['code' => 'GST_28', 'name' => 'GST 28%', 'rate' => 28],
        ];
    }

    /** @return list<array{code:string,name:string,slab:string}> */
    public static function hsnCodes(): array
    {
        return [
            ['code' => '252329', 'name' => 'Portland cement', 'slab' => 'GST_28'],
            ['code' => '250510', 'name' => 'Silica sands / construction sand', 'slab' => 'GST_5'],
            ['code' => '251710', 'name' => 'Pebbles, gravel, crushed stone', 'slab' => 'GST_5'],
            ['code' => '721420', 'name' => 'TMT / deformed bars', 'slab' => 'GST_18'],
            ['code' => '721049', 'name' => 'Galvanised steel sheets', 'slab' => 'GST_18'],
            ['code' => '680221', 'name' => 'Marble / granite tiles & slabs', 'slab' => 'GST_18'],
            ['code' => '680223', 'name' => 'Granite / other monumental stone', 'slab' => 'GST_18'],
            ['code' => '690721', 'name' => 'Ceramic flags & paving', 'slab' => 'GST_18'],
            ['code' => '691010', 'name' => 'Ceramic sanitary fixtures', 'slab' => 'GST_18'],
            ['code' => '848180', 'name' => 'Taps, cocks, valves & similar appliances', 'slab' => 'GST_18'],
            ['code' => '732490', 'name' => 'Sanitary ware of iron / steel', 'slab' => 'GST_18'],
            ['code' => '392290', 'name' => 'Sanitary articles of plastics (cistern / seat)', 'slab' => 'GST_18'],
            ['code' => '350691', 'name' => 'Adhesives based on polymers (solvent cement)', 'slab' => 'GST_18'],
            ['code' => '853650', 'name' => 'Switches / push-buttons for ≤1000V', 'slab' => 'GST_18'],
            ['code' => '940511', 'name' => 'Chandeliers & ceiling / wall lighting', 'slab' => 'GST_18'],
            ['code' => '320910', 'name' => 'Paints based on acrylic', 'slab' => 'GST_18'],
            ['code' => '321490', 'name' => 'Non-refractory surfacing (putty)', 'slab' => 'GST_18'],
            ['code' => '391723', 'name' => 'PVC pipes & fittings', 'slab' => 'GST_18'],
            ['code' => '730890', 'name' => 'Steel structures / scaffolding', 'slab' => 'GST_18'],
            ['code' => '440710', 'name' => 'Coniferous lumber / timber', 'slab' => 'GST_18'],
            ['code' => '440799', 'name' => 'Other wood sawn / chipped', 'slab' => 'GST_18'],
            ['code' => '441231', 'name' => 'Plywood / veneered panels', 'slab' => 'GST_18'],
            ['code' => '441820', 'name' => 'Doors & frames of wood', 'slab' => 'GST_18'],
            ['code' => '830140', 'name' => 'Locks / door fittings', 'slab' => 'GST_18'],
            ['code' => '830210', 'name' => 'Hinges', 'slab' => 'GST_18'],
            ['code' => '830241', 'name' => 'Base metal mountings for buildings', 'slab' => 'GST_18'],
            ['code' => '700719', 'name' => 'Toughened glass', 'slab' => 'GST_18'],
            ['code' => '760421', 'name' => 'Aluminium hollow profiles', 'slab' => 'GST_18'],
            ['code' => '854449', 'name' => 'Electric conductors / wires', 'slab' => 'GST_18'],
            ['code' => '853620', 'name' => 'Circuit breakers / MCB', 'slab' => 'GST_18'],
            ['code' => '940540', 'name' => 'Lighting fittings', 'slab' => 'GST_18'],
            ['code' => '681011', 'name' => 'Building blocks of cement', 'slab' => 'GST_18'],
            ['code' => '680710', 'name' => 'Asphalt / bitumen rolls', 'slab' => 'GST_18'],
            ['code' => '400821', 'name' => 'Rubber sheets / pads', 'slab' => 'GST_18'],
            ['code' => '380850', 'name' => 'Waterproofing compounds', 'slab' => 'GST_18'],
            ['code' => '731700', 'name' => 'Nails / screws / tacks', 'slab' => 'GST_18'],
            ['code' => '630533', 'name' => 'Sacks of polyethylene / PP', 'slab' => 'GST_5'],
            ['code' => '392690', 'name' => 'Other plastic articles', 'slab' => 'GST_18'],
            ['code' => '650610', 'name' => 'Safety headgear', 'slab' => 'GST_12'],
        ];
    }

    /** @return list<array{code:string,name:string}> */
    public static function itemGroups(): array
    {
        return [
            ['code' => 'CEMENT', 'name' => 'Cement & binders'],
            ['code' => 'AGG', 'name' => 'Aggregates & sand'],
            ['code' => 'STEEL', 'name' => 'Steel & reinforcement'],
            ['code' => 'BRICK', 'name' => 'Bricks & blocks'],
            ['code' => 'TILE', 'name' => 'Tiles & stone slabs'],
            ['code' => 'LUMBER', 'name' => 'Lumber & timber'],
            ['code' => 'FIT', 'name' => 'Fittings & hardware'],
            ['code' => 'PAINT', 'name' => 'Paints & finishes'],
            ['code' => 'PLUMB', 'name' => 'Plumbing'],
            ['code' => 'ELEC', 'name' => 'Electrical'],
            ['code' => 'WOOD', 'name' => 'Wood & doors'],
            ['code' => 'GLASS', 'name' => 'Glass & aluminium'],
            ['code' => 'CHEM', 'name' => 'Chemicals & waterproofing'],
            ['code' => 'MISC', 'name' => 'Misc site materials'],
        ];
    }

    /**
     * Optional seed packs — shown in Seed Catalog UI. Nothing here is default-seeded.
     *
     * @return array<string,array{label:string,icon:string,hint:string}>
     */
    public static function packs(): array
    {
        return [
            'cement'     => ['label' => 'Cement', 'icon' => 'bi-bag', 'hint' => 'OPC / PPC / PSC / white cement'],
            'aggregates' => ['label' => 'Aggregates & sand', 'icon' => 'bi-circle-square', 'hint' => 'Sand, metal, grit'],
            'steel'      => ['label' => 'Steel', 'icon' => 'bi-subtract', 'hint' => 'TMT, mesh, angles, sheets'],
            'bricks'     => ['label' => 'Bricks & blocks', 'icon' => 'bi-grid-3x2', 'hint' => 'Clay, fly ash, AAC'],
            'slabs'      => ['label' => 'Slabs & stone', 'icon' => 'bi-grid-3x3', 'hint' => 'Granite / marble slabs & tiles'],
            'lumber'     => ['label' => 'Lumber & timber', 'icon' => 'bi-tree', 'hint' => 'Sal, teak, pine, battens'],
            'fittings'   => ['label' => 'Fittings', 'icon' => 'bi-tools', 'hint' => 'Door / window / false-ceiling lights / buttons'],
            'plumbing'   => ['label' => 'Plumbing', 'icon' => 'bi-droplet', 'hint' => 'Pipes, basins (wall/table/corner), sanitary, taps'],
            'electrical' => ['label' => 'Electrical', 'icon' => 'bi-lightning', 'hint' => 'Wire, MCB, modular switches, panels'],
            'paint'      => ['label' => 'Paints & finishes', 'icon' => 'bi-palette', 'hint' => 'Emulsion, putty, enamel'],
            'wood_doors' => ['label' => 'Wood & doors', 'icon' => 'bi-door-closed', 'hint' => 'Plywood, flush doors, frames'],
            'glass'      => ['label' => 'Glass & aluminium', 'icon' => 'bi-window', 'hint' => 'Glass panes, aluminium sections'],
            'chemicals'  => ['label' => 'Chemicals', 'icon' => 'bi-droplet-half', 'hint' => 'Waterproofing, admixture, epoxy'],
            'misc'       => ['label' => 'Site & safety', 'icon' => 'bi-box-seam', 'hint' => 'Scaffolding, nails, PPE'],
        ];
    }

    /**
     * Full optional material catalog. Each row has a pack key for UI grouping.
     *
     * @return list<array{sku:string,name:string,group:string,unit:string,gst:float,hsn:string,category:string,barcode:string,pack:string}>
     */
    public static function materials(): array
    {
        $rows = [
            // —— Cement ——
            ['CEM-OPC43', 'OPC 43 Grade Cement', 'CEMENT', 'BAG', 28, '252329', 'Cement', '8901001', 'cement'],
            ['CEM-OPC53', 'OPC 53 Grade Cement', 'CEMENT', 'BAG', 28, '252329', 'Cement', '8901002', 'cement'],
            ['CEM-PPC', 'PPC Cement', 'CEMENT', 'BAG', 28, '252329', 'Cement', '8901003', 'cement'],
            ['CEM-PSC', 'PSC Cement', 'CEMENT', 'BAG', 28, '252329', 'Cement', '8901004', 'cement'],
            ['CEM-WHITE', 'White Cement 1 Kg', 'CEMENT', 'KG', 28, '252329', 'Cement', '8901005', 'cement'],
            ['CEM-SRC', 'Sulphate Resistant Cement', 'CEMENT', 'BAG', 28, '252329', 'Cement', '8901006', 'cement'],

            // —— Aggregates ——
            ['AGG-SAND-FINE', 'River Sand Fine', 'AGG', 'CUM', 5, '250510', 'Sand', '8901101', 'aggregates'],
            ['AGG-SAND-CRS', 'Coarse Sand', 'AGG', 'CUM', 5, '250510', 'Sand', '8901102', 'aggregates'],
            ['AGG-M-SAND', 'Manufactured Sand (M-Sand)', 'AGG', 'CUM', 5, '250510', 'Sand', '8901103', 'aggregates'],
            ['AGG-20MM', 'Crushed Aggregate 20 mm', 'AGG', 'CUM', 5, '251710', 'Aggregate', '8901104', 'aggregates'],
            ['AGG-10MM', 'Crushed Aggregate 10 mm', 'AGG', 'CUM', 5, '251710', 'Aggregate', '8901105', 'aggregates'],
            ['AGG-40MM', 'Crushed Aggregate 40 mm', 'AGG', 'CUM', 5, '251710', 'Aggregate', '8901106', 'aggregates'],
            ['AGG-METAL', 'Stone Metal / Grit', 'AGG', 'CUM', 5, '251710', 'Aggregate', '8901107', 'aggregates'],
            ['AGG-MURUM', 'Murum / Soft Rock', 'AGG', 'CUM', 5, '251710', 'Aggregate', '8901108', 'aggregates'],

            // —— Steel ——
            ['STL-TMT8', 'TMT Bar 8 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901201', 'steel'],
            ['STL-TMT10', 'TMT Bar 10 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901202', 'steel'],
            ['STL-TMT12', 'TMT Bar 12 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901203', 'steel'],
            ['STL-TMT16', 'TMT Bar 16 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901204', 'steel'],
            ['STL-TMT20', 'TMT Bar 20 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901205', 'steel'],
            ['STL-TMT25', 'TMT Bar 25 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901206', 'steel'],
            ['STL-TMT32', 'TMT Bar 32 mm', 'STEEL', 'KG', 18, '721420', 'Steel', '8901207', 'steel'],
            ['STL-BIND', 'Binding Wire', 'STEEL', 'KG', 18, '721420', 'Steel', '8901208', 'steel'],
            ['STL-MESH', 'Weld Mesh', 'STEEL', 'SQM', 18, '721420', 'Steel', '8901209', 'steel'],
            ['STL-ANGLE', 'MS Angle', 'STEEL', 'KG', 18, '730890', 'Steel', '8901210', 'steel'],
            ['STL-CHANNEL', 'MS Channel', 'STEEL', 'KG', 18, '730890', 'Steel', '8901211', 'steel'],
            ['STL-SHEET', 'GI Sheet', 'STEEL', 'SQM', 18, '721049', 'Steel', '8901212', 'steel'],

            // —— Bricks ——
            ['BRK-CLAY', 'Clay Brick', 'BRICK', 'NOS', 5, '681011', 'Bricks', '8901301', 'bricks'],
            ['BRK-FLY', 'Fly Ash Brick', 'BRICK', 'NOS', 12, '681011', 'Bricks', '8901302', 'bricks'],
            ['BRK-AAC', 'AAC Block 600x200x100', 'BRICK', 'NOS', 12, '681011', 'Blocks', '8901303', 'bricks'],
            ['BRK-AAC150', 'AAC Block 600x200x150', 'BRICK', 'NOS', 12, '681011', 'Blocks', '8901304', 'bricks'],
            ['BRK-CONC', 'Solid Concrete Block', 'BRICK', 'NOS', 12, '681011', 'Blocks', '8901305', 'bricks'],

            // —— Slabs & stone / tiles ——
            ['TIL-VIT600', 'Vitrified Tile 600x600', 'TILE', 'SQM', 18, '690721', 'Tiles', '8901401', 'slabs'],
            ['TIL-VIT800', 'Vitrified Tile 800x800', 'TILE', 'SQM', 18, '690721', 'Tiles', '8901402', 'slabs'],
            ['TIL-CER300', 'Ceramic Wall Tile 300x450', 'TILE', 'SQM', 18, '690721', 'Tiles', '8901403', 'slabs'],
            ['TIL-PARK', 'Parking Tile', 'TILE', 'SQM', 18, '690721', 'Tiles', '8901404', 'slabs'],
            ['SLB-GRAN', 'Granite Slab', 'TILE', 'SQM', 18, '680221', 'Slab', '8901405', 'slabs'],
            ['SLB-MARB', 'Marble Slab', 'TILE', 'SQM', 18, '680221', 'Slab', '8901406', 'slabs'],
            ['SLB-KOTA', 'Kota Stone Slab', 'TILE', 'SQM', 18, '680223', 'Slab', '8901407', 'slabs'],
            ['SLB-KADAPPA', 'Kadappa Slab', 'TILE', 'SQM', 18, '680223', 'Slab', '8901408', 'slabs'],
            ['SLB-SANDSTONE', 'Sandstone Slab', 'TILE', 'SQM', 18, '680223', 'Slab', '8901409', 'slabs'],

            // —— Lumber & timber ——
            ['LMB-SAL', 'Sal Wood Timber', 'LUMBER', 'CFT', 18, '440799', 'Lumber', '8902201', 'lumber'],
            ['LMB-TEAK', 'Teak Wood Timber', 'LUMBER', 'CFT', 18, '440799', 'Lumber', '8902202', 'lumber'],
            ['LMB-PINE', 'Pine Wood Timber', 'LUMBER', 'CFT', 18, '440710', 'Lumber', '8902203', 'lumber'],
            ['LMB-MANGO', 'Mango Wood Timber', 'LUMBER', 'CFT', 18, '440799', 'Lumber', '8902204', 'lumber'],
            ['LMB-BATTEN', 'Ceiling Batten 50x25', 'LUMBER', 'RMT', 18, '440799', 'Lumber', '8902205', 'lumber'],
            ['LMB-PLANK', 'Timber Plank 1 inch', 'LUMBER', 'CFT', 18, '440799', 'Lumber', '8902206', 'lumber'],
            ['LMB-POLE', 'Ballie / Eucalyptus Pole', 'LUMBER', 'NOS', 18, '440799', 'Lumber', '8902207', 'lumber'],
            ['LMB-SHUT', 'Shuttering Timber', 'LUMBER', 'CFT', 18, '440799', 'Formwork', '8902208', 'lumber'],

            // —— Fittings (door / bath / false-ceiling lights / buttons) ——
            // barcode holds maker / purchase identity code where known
            ['FIT-HINGE4', 'Door Hinge 4 inch SS', 'FIT', 'NOS', 18, '830210', 'Fitting', 'HINGE-4SS', 'fittings'],
            ['FIT-HINGE5', 'Door Hinge 5 inch SS', 'FIT', 'NOS', 18, '830210', 'Fitting', 'HINGE-5SS', 'fittings'],
            ['FIT-LOCK-MORT', 'Mortise Lock Set', 'FIT', 'SET', 18, '830140', 'Fitting', 'LOCK-MORT', 'fittings'],
            ['FIT-LOCK-CYL', 'Cylinder Night Latch', 'FIT', 'NOS', 18, '830140', 'Fitting', 'LOCK-CYL', 'fittings'],
            ['FIT-HANDLE', 'Door Handle Pair Lever', 'FIT', 'SET', 18, '830241', 'Fitting', 'HANDLE-LVR', 'fittings'],
            ['FIT-TOWER', 'Tower Bolt 6 inch', 'FIT', 'NOS', 18, '830241', 'Fitting', 'TBOLT-6', 'fittings'],
            ['FIT-ALDROP', 'Aldrop 12 inch', 'FIT', 'NOS', 18, '830241', 'Fitting', 'ALDROP-12', 'fittings'],
            ['FIT-DOORSTOP', 'Door Stopper Floor', 'FIT', 'NOS', 18, '830241', 'Fitting', 'DSTOP-FL', 'fittings'],
            ['FIT-WINDOW', 'Window Stay / Casement', 'FIT', 'NOS', 18, '830241', 'Fitting', 'WSTAY', 'fittings'],
            ['FIT-SLIDING', 'Sliding Door Roller Set', 'FIT', 'SET', 18, '830241', 'Fitting', 'SLIDE-SET', 'fittings'],
            ['FIT-CAB-HINGE', 'Cabinet Soft-close Hinge', 'FIT', 'NOS', 18, '830210', 'Fitting', 'CAB-HINGE', 'fittings'],
            ['FIT-KNOB', 'Drawer Knob', 'FIT', 'NOS', 18, '830241', 'Fitting', 'DRW-KNOB', 'fittings'],
            ['FIT-SS-RAIL', 'SS Grab Rail 600 mm', 'FIT', 'NOS', 18, '830241', 'Fitting', 'GRAB-600', 'fittings'],
            ['FIT-TOWEL', 'Towel Rod SS 600 mm', 'FIT', 'NOS', 18, '830241', 'Fitting', 'TOWEL-600', 'fittings'],
            ['FIT-SOAP', 'Soap Dish Chrome', 'FIT', 'NOS', 18, '830241', 'Fitting', 'SOAP-CH', 'fittings'],
            ['FIT-ROBE', 'Robe Hook Twin', 'FIT', 'NOS', 18, '830241', 'Fitting', 'ROBE-2', 'fittings'],
            ['FIT-MIRROR', 'Bathroom Bracket Set', 'FIT', 'SET', 18, '830241', 'Fitting', 'MIR-BRK', 'fittings'],
            // False-ceiling / lighting fittings (purchase identity in barcode)
            ['FIT-LED-DL3', 'LED Downlight 3W Round Cutout', 'FIT', 'NOS', 18, '940540', 'Lighting', 'DL-3W-RD', 'fittings'],
            ['FIT-LED-DL7', 'LED Downlight 7W Round Cutout', 'FIT', 'NOS', 18, '940540', 'Lighting', 'DL-7W-RD', 'fittings'],
            ['FIT-LED-DL12', 'LED Downlight 12W Square', 'FIT', 'NOS', 18, '940540', 'Lighting', 'DL-12W-SQ', 'fittings'],
            ['FIT-LED-PN12', 'LED Panel 12W 2x2 False Ceiling', 'FIT', 'NOS', 18, '940540', 'Lighting', 'PN-12W-2X2', 'fittings'],
            ['FIT-LED-PN18', 'LED Panel 18W 2x2 False Ceiling', 'FIT', 'NOS', 18, '940540', 'Lighting', 'PN-18W-2X2', 'fittings'],
            ['FIT-LED-PN36', 'LED Panel 36W 2x2 False Ceiling', 'FIT', 'NOS', 18, '940540', 'Lighting', 'PN-36W-2X2', 'fittings'],
            ['FIT-LED-COVE', 'LED Cove Strip 24V per m', 'FIT', 'RMT', 18, '940540', 'Lighting', 'COVE-24V', 'fittings'],
            ['FIT-LED-SPOT', 'LED Spot / Track 12W', 'FIT', 'NOS', 18, '940511', 'Lighting', 'SPOT-12W', 'fittings'],
            ['FIT-CEIL-FANH', 'Ceiling Fan Hook / Clamp', 'FIT', 'NOS', 18, '830241', 'Fitting', 'FAN-HOOK', 'fittings'],
            // Buttons / modular face plates
            ['FIT-BTN-BELL', 'Bell Push Button Modular', 'FIT', 'NOS', 18, '853650', 'Button', 'BTN-BELL', 'fittings'],
            ['FIT-BTN-6A', 'Modular Switch 6A 1-way', 'FIT', 'NOS', 18, '853650', 'Button', 'SW-6A-1W', 'fittings'],
            ['FIT-BTN-16A', 'Modular Switch 16A 1-way', 'FIT', 'NOS', 18, '853650', 'Button', 'SW-16A-1W', 'fittings'],
            ['FIT-BTN-2W', 'Modular Switch 6A 2-way', 'FIT', 'NOS', 18, '853650', 'Button', 'SW-6A-2W', 'fittings'],
            ['FIT-BTN-DIM', 'Modular Dimmer Fan Regulator', 'FIT', 'NOS', 18, '853650', 'Button', 'FAN-REG', 'fittings'],
            ['FIT-PLATE-2M', 'Modular Plate 2M', 'FIT', 'NOS', 18, '853650', 'Button', 'PLT-2M', 'fittings'],
            ['FIT-PLATE-8M', 'Modular Plate 8M', 'FIT', 'NOS', 18, '853650', 'Button', 'PLT-8M', 'fittings'],

            // —— Plumbing (pipes + sanitary with purchase-style identity) ——
            ['PLB-PVC20', 'PVC Pipe 20 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-20', 'plumbing'],
            ['PLB-PVC25', 'PVC Pipe 25 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-25', 'plumbing'],
            ['PLB-PVC32', 'PVC Pipe 32 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-32', 'plumbing'],
            ['PLB-PVC40', 'PVC Pipe 40 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-40', 'plumbing'],
            ['PLB-PVC50', 'PVC Pipe 50 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-50', 'plumbing'],
            ['PLB-PVC75', 'PVC Pipe 75 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-75', 'plumbing'],
            ['PLB-PVC110', 'PVC Pipe 110 mm', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'PVC-110', 'plumbing'],
            ['PLB-CPVC20', 'CPVC Pipe 20 mm SDR-11', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'CPVC-20', 'plumbing'],
            ['PLB-CPVC25', 'CPVC Pipe 25 mm SDR-11', 'PLUMB', 'RMT', 18, '391723', 'Plumbing', 'CPVC-25', 'plumbing'],
            ['PLB-ELBOW20', 'PVC Elbow 20 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'ELB-PVC20', 'plumbing'],
            ['PLB-ELBOW25', 'PVC Elbow 25 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'ELB-PVC25', 'plumbing'],
            ['PLB-TEE25', 'PVC Tee 25 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'TEE-PVC25', 'plumbing'],
            ['PLB-COUPL25', 'PVC Coupler 25 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'CPL-PVC25', 'plumbing'],
            ['PLB-UNION25', 'CPVC Union 25 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'UN-CPVC25', 'plumbing'],
            ['PLB-SOLV', 'PVC Solvent Cement 100 ml', 'PLUMB', 'NOS', 18, '350691', 'Plumbing', 'SOLV-100', 'plumbing'],
            // Wash basins — mount type kept distinct (purchase identity in barcode)
            ['PLB-WHB', 'Wash Basin Pedestal Generic', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'WHB-PED', 'plumbing'],
            ['PLB-WHB-WALL', 'Wash Basin Wall Mount', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'WHB-WALL', 'plumbing'],
            ['PLB-WHB-TABLE', 'Wash Basin Table Top / Counter', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'WHB-TABLE', 'plumbing'],
            ['PLB-WHB-CORNER', 'Wash Basin Corner', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'WHB-CORNER', 'plumbing'],
            ['PLB-WHB-UQ', 'Wash Basin Under-counter', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'WHB-UC', 'plumbing'],
            // Brand-style catalogue lines (SKU + barcode = purchase match like Jaquar Fusion S-23242)
            ['JQ-FUS-S23242', 'Jaquar Fusion Wash Basin Wall Mount S-23242', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'S-23242', 'plumbing'],
            ['JQ-CNS-CNSWHT', 'Jaquar Contessa Wash Basin Table Top CNS-WHT-7053', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'CNS-WHT-7053', 'plumbing'],
            ['HQ-CAT-51001', 'Hindware Catalina Wall Basin 51001', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', '51001', 'plumbing'],
            ['CR-ORC-10070', 'Cera Orchid Corner Basin 10070', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', '10070', 'plumbing'],
            // Closets / cisterns
            ['PLB-WC', 'Western Closet Floor Mount P-Trap', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'EWC-P', 'plumbing'],
            ['PLB-WC-S', 'Western Closet Floor Mount S-Trap', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'EWC-S', 'plumbing'],
            ['PLB-WC-WALL', 'Wall Hung Closet', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'EWC-WH', 'plumbing'],
            ['PLB-ORISSA', 'Orissa Pan Indian Closet', 'PLUMB', 'NOS', 18, '691010', 'Sanitary', 'ORISSA', 'plumbing'],
            ['PLB-CIST', 'PVC Cistern Dual Flush', 'PLUMB', 'NOS', 18, '392290', 'Sanitary', 'CIST-DF', 'plumbing'],
            ['PLB-SEAT', 'WC Soft-close Seat Cover', 'PLUMB', 'NOS', 18, '392290', 'Sanitary', 'SEAT-SC', 'plumbing'],
            // Taps / mixers (maker code in barcode)
            ['PLB-TAP', 'Pillar Cock Chrome', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'PILLAR', 'plumbing'],
            ['PLB-TAP-ANG', 'Angle Cock Chrome', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'ANGLE', 'plumbing'],
            ['PLB-TAP-BIB', 'Bib Cock Chrome', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'BIB', 'plumbing'],
            ['PLB-MIX-BASIN', 'Basin Mixer Single Lever', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'MIX-BASIN', 'plumbing'],
            ['PLB-MIX-SINK', 'Sink Mixer Wall Mount', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'MIX-SINK', 'plumbing'],
            ['PLB-MIX-SHOW', 'Shower Mixer Divertor', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'MIX-SHOW', 'plumbing'],
            ['JQ-FLP-FLR5011', 'Jaquar Florentine Pillar Cock FLR-CHR-5011', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'FLR-CHR-5011', 'plumbing'],
            ['JQ-OPP-OPP15037P', 'Jaquar Opus Health Faucet OPP-CHR-15037P', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'OPP-CHR-15037P', 'plumbing'],
            ['PLB-HEALTH', 'Health Faucet with Hook', 'PLUMB', 'SET', 18, '848180', 'Tap', 'HEALTH', 'plumbing'],
            ['PLB-SHOW-ARM', 'Shower Arm 300 mm', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'SHARM-300', 'plumbing'],
            ['PLB-SHOW-HEAD', 'Overhead Shower 100 mm', 'PLUMB', 'NOS', 18, '848180', 'Tap', 'SHHEAD-100', 'plumbing'],
            ['PLB-WASTE', 'Basin Waste Coupling 32 mm', 'PLUMB', 'NOS', 18, '848180', 'Plumbing', 'WASTE-32', 'plumbing'],
            ['PLB-BOTTLE', 'Bottle Trap SS 32 mm', 'PLUMB', 'NOS', 18, '732490', 'Plumbing', 'BTRAP-32', 'plumbing'],
            ['PLB-FLOORTRAP', 'Nahani / Floor Trap 110 mm', 'PLUMB', 'NOS', 18, '391723', 'Plumbing', 'NTRAP-110', 'plumbing'],
            ['PLB-GULLY', 'Gully Trap', 'PLUMB', 'NOS', 18, '691010', 'Plumbing', 'GULLY', 'plumbing'],

            // —— Electrical ——
            ['ELC-WIRE15', 'Copper Wire 1.5 sqmm', 'ELEC', 'RMT', 18, '854449', 'Electrical', 'CU-1.5', 'electrical'],
            ['ELC-WIRE25', 'Copper Wire 2.5 sqmm', 'ELEC', 'RMT', 18, '854449', 'Electrical', 'CU-2.5', 'electrical'],
            ['ELC-WIRE40', 'Copper Wire 4 sqmm', 'ELEC', 'RMT', 18, '854449', 'Electrical', 'CU-4.0', 'electrical'],
            ['ELC-WIRE60', 'Copper Wire 6 sqmm', 'ELEC', 'RMT', 18, '854449', 'Electrical', 'CU-6.0', 'electrical'],
            ['ELC-MCB16', 'MCB 16 Amp SP', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'MCB-16SP', 'electrical'],
            ['ELC-MCB32', 'MCB 32 Amp SP', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'MCB-32SP', 'electrical'],
            ['ELC-MCB63', 'MCB 63 Amp DP', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'MCB-63DP', 'electrical'],
            ['ELC-RCCB', 'RCCB 40A 30mA', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'RCCB-40', 'electrical'],
            ['ELC-SW', 'Modular Switch 6A', 'ELEC', 'NOS', 18, '853650', 'Electrical', 'SW-6A', 'electrical'],
            ['ELC-SKT', 'Modular Socket 6A', 'ELEC', 'NOS', 18, '853650', 'Electrical', 'SKT-6A', 'electrical'],
            ['ELC-SKT16', 'Modular Socket 16A', 'ELEC', 'NOS', 18, '853650', 'Electrical', 'SKT-16A', 'electrical'],
            ['ELC-DB', 'Distribution Board 8-way SPN', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'DB-8SPN', 'electrical'],
            ['ELC-DB12', 'Distribution Board 12-way SPN', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'DB-12SPN', 'electrical'],
            ['ELC-LED12', 'LED Panel 12W Surface', 'ELEC', 'NOS', 18, '940540', 'Lighting', 'LED-PN12', 'electrical'],
            ['ELC-LED18', 'LED Panel 18W Surface', 'ELEC', 'NOS', 18, '940540', 'Lighting', 'LED-PN18', 'electrical'],
            ['ELC-BULK', 'Bulkhead Light IP65', 'ELEC', 'NOS', 18, '940540', 'Lighting', 'BULK-IP65', 'electrical'],
            ['ELC-CONDUIT', 'PVC Conduit 20 mm', 'ELEC', 'RMT', 18, '391723', 'Electrical', 'COND-20', 'electrical'],
            ['ELC-FANBOX', 'Ceiling Fan Box Metal', 'ELEC', 'NOS', 18, '853620', 'Electrical', 'FANBOX', 'electrical'],

            // —— Paint ——
            ['PNT-INT', 'Interior Emulsion Paint', 'PAINT', 'LTR', 18, '320910', 'Paint', '8901501', 'paint'],
            ['PNT-EXT', 'Exterior Emulsion Paint', 'PAINT', 'LTR', 18, '320910', 'Paint', '8901502', 'paint'],
            ['PNT-PRIM', 'Primer', 'PAINT', 'LTR', 18, '320910', 'Paint', '8901503', 'paint'],
            ['PNT-PUTTY', 'Wall Putty', 'PAINT', 'KG', 18, '321490', 'Paint', '8901504', 'paint'],
            ['PNT-ENAM', 'Enamel Paint', 'PAINT', 'LTR', 18, '320910', 'Paint', '8901505', 'paint'],
            ['PNT-DIST', 'Distemper', 'PAINT', 'KG', 18, '320910', 'Paint', '8901506', 'paint'],

            // —— Wood & doors ——
            ['WOD-PLY12', 'Plywood 12 mm', 'WOOD', 'SQM', 18, '441231', 'Wood', '8901801', 'wood_doors'],
            ['WOD-PLY18', 'Plywood 18 mm', 'WOOD', 'SQM', 18, '441231', 'Wood', '8901802', 'wood_doors'],
            ['WOD-FLUSH', 'Flush Door 30 mm', 'WOOD', 'NOS', 18, '441820', 'Doors', '8901803', 'wood_doors'],
            ['WOD-TEAK', 'Teak Door Frame', 'WOOD', 'RMT', 18, '441820', 'Doors', '8901804', 'wood_doors'],
            ['WOD-MDF', 'MDF Board 18 mm', 'WOOD', 'SQM', 18, '441231', 'Wood', '8901805', 'wood_doors'],

            // —— Glass ——
            ['GLS-CLR5', 'Clear Glass 5 mm', 'GLASS', 'SQM', 18, '700719', 'Glass', '8901901', 'glass'],
            ['GLS-TUF', 'Toughened Glass 8 mm', 'GLASS', 'SQM', 18, '700719', 'Glass', '8901902', 'glass'],
            ['GLS-ALU', 'Aluminium Section', 'GLASS', 'KG', 18, '760421', 'Aluminium', '8901903', 'glass'],

            // —— Chemicals ——
            ['CHM-WP', 'Waterproofing Compound', 'CHEM', 'LTR', 18, '380850', 'Chemical', '8902001', 'chemicals'],
            ['CHM-ADMIX', 'Concrete Admixture', 'CHEM', 'LTR', 18, '380850', 'Chemical', '8902002', 'chemicals'],
            ['CHM-EPOXY', 'Epoxy Grout', 'CHEM', 'KG', 18, '380850', 'Chemical', '8902003', 'chemicals'],
            ['CHM-BIT', 'Bitumen Felt', 'CHEM', 'ROLL', 18, '680710', 'Waterproof', '8902004', 'chemicals'],

            // —— Misc / site ——
            ['MSC-SCAFF', 'Scaffolding Cuplock', 'MISC', 'NOS', 18, '730890', 'Scaffolding', '8902101', 'misc'],
            ['MSC-PROP', 'Acrow Prop', 'MISC', 'NOS', 18, '730890', 'Scaffolding', '8902102', 'misc'],
            ['MSC-NAIL', 'Wire Nails', 'MISC', 'KG', 18, '731700', 'Hardware', '8902103', 'misc'],
            ['MSC-SCREW', 'Wood Screws Pack', 'MISC', 'BOX', 18, '731700', 'Hardware', '8902104', 'misc'],
            ['MSC-CEMENTBAG', 'Empty Cement Bag', 'MISC', 'NOS', 5, '630533', 'Misc', '8902105', 'misc'],
            ['MSC-SHUT', 'Shuttering Plywood', 'MISC', 'SQM', 18, '441231', 'Formwork', '8902106', 'misc'],
            ['MSC-CONE', 'Traffic Cone', 'MISC', 'NOS', 18, '392690', 'Safety', '8902107', 'misc'],
            ['MSC-HELMET', 'Safety Helmet', 'MISC', 'NOS', 12, '650610', 'Safety', '8902108', 'misc'],
        ];

        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'sku'      => $r[0],
                'name'     => $r[1],
                'group'    => $r[2],
                'unit'     => $r[3],
                'gst'      => (float) $r[4],
                'hsn'      => $r[5],
                'category' => $r[6],
                'barcode'  => $r[7],
                'pack'     => $r[8],
            ];
        }

        return $out;
    }

    /** @return list<array{sku:string,name:string,group:string,unit:string,gst:float,hsn:string,category:string,barcode:string,pack:string}> */
    public static function materialsByPack(string $pack): array
    {
        $pack = trim($pack);
        if ($pack === '' || $pack === 'all') {
            return self::materials();
        }

        return array_values(array_filter(
            self::materials(),
            static fn (array $m): bool => ($m['pack'] ?? '') === $pack
        ));
    }

    /** @return array<string,array{sku:string,name:string,group:string,unit:string,gst:float,hsn:string,category:string,barcode:string,pack:string}> */
    public static function materialsBySku(): array
    {
        $map = [];
        foreach (self::materials() as $m) {
            $map[$m['sku']] = $m;
        }

        return $map;
    }
}
