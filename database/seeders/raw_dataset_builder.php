<?php

// Return complete raw dataset for 6 roots up to Level 2 (3 digits NIT)
// Matches exact canonical structure from PDF Dzurriyah KH. Ibrohim Ghozali
return [
    'schema_version' => 3,
    'source' => 'pdf_dzurriyah_ibrahim_ghozali_2022',
    'roots' => [
        // =========================================================================
        // 1. BANI ROISAH
        // =========================================================================
        [
            'family_tree_id' => '1',
            'nit' => '1',
            'full_name' => 'ROISAH',
            'gender' => null,
            'address' => 'Bedi Babadan Ponorogo',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'K. Iskandar',
                        'gender' => null,
                        'address' => 'Bedi Babadan Ponorogo',
                    ],
                    'children' => [
                        // 1.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '1.1',
                            'full_name' => 'Mohammad Hardjo',
                            'gender' => null,
                            'address' => 'Ngunut Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'S. Yasin',
                                        'gender' => null,
                                        'address' => 'Ngunut Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.1.1', 'full_name' => 'Prawoto/H.Thohir', 'gender' => null, 'birth_year' => '1907', 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sulanjari', 'gender' => null, 'address' => 'Ngunut Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.1.2', 'full_name' => 'Suwandi', 'gender' => null, 'birth_year' => '1915', 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Saudatun', 'gender' => null, 'address' => 'Ngunut Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.1.3', 'full_name' => 'Sarengat', 'gender' => null, 'birth_year' => '1918', 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sarmik', 'gender' => null, 'address' => 'Ngunut Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.1.4', 'full_name' => 'Muhammad', 'gender' => null, 'birth_year' => '1924', 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Supiyatun', 'gender' => null, 'address' => 'Ngunut Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '1.1.5', 'full_name' => 'Masrikah', 'gender' => null, 'birth_year' => '1929', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "H. Sya'roni", 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '1.1.6', 'full_name' => 'Wulanatin', 'gender' => null, 'birth_year' => '1937', 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Hamidi', 'gender' => null, 'address' => 'Ngunut Babadan Ponorogo']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '1.2',
                            'full_name' => 'Abu Thoyib',
                            'gender' => null,
                            'birth_year' => '1913',
                            'address' => 'Jarakan Banyudono Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Tasmiyah',
                                        'gender' => null,
                                        'address' => 'Jarakan Banyudono Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.2.1', 'full_name' => 'Muntik', 'gender' => null, 'birth_year' => '1913', 'address' => 'Jl. Sultan Agung 82 Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Rusni', 'gender' => null, 'address' => 'Jl. Sultan Agung 82 Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.2.2', 'full_name' => "Mar'ah", 'gender' => null, 'birth_year' => null, 'address' => 'Jl. KHA. Dahlan 108 Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Abd. Ghoni', 'gender' => null, 'address' => 'Jl. KHA. Dahlan 108 Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.2.3', 'full_name' => 'Marutin', 'gender' => null, 'birth_year' => null, 'address' => 'Jl. Soekarno Hatta 327 Po', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Marjuned', 'gender' => null, 'address' => 'Jl. Soekarno Hatta 327 Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.2.4', 'full_name' => 'Asmuri', 'gender' => null, 'birth_year' => null, 'address' => 'Jl. Tangga Tanah 79 Palembang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Maimunah', 'gender' => null, 'address' => 'Palembang Sumatera']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '1.2.5', 'full_name' => 'Asmini', 'gender' => null, 'birth_year' => null, 'address' => 'Sumatera', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'A Thohari', 'gender' => null, 'address' => 'Sumatera']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '1.2.6', 'full_name' => 'Waras / Rasmiana', 'gender' => null, 'birth_year' => '1930', 'address' => 'Jrengik Sampang Madura', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'M. Slamet', 'gender' => null, 'address' => 'Sampang Madura']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '1.2.7', 'full_name' => "Asmi'in", 'gender' => null, 'birth_year' => null, 'address' => 'Jl. Soekarno Hatta 321 Po', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hadi S', 'gender' => null, 'address' => 'Jl. Soekarno Hatta 321 Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 8, 'nit' => '1.2.8', 'full_name' => 'Aspingah', 'gender' => null, 'birth_year' => '1946', 'address' => 'Barat Pasar Dolopo Madiun', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sutanto', 'gender' => null, 'address' => 'Dolopo Madiun']]]],
                                        ['is_biological' => true, 'lineage_order' => 9, 'child_order' => 9, 'nit' => '1.2.9', 'full_name' => 'Nor Wibowo', 'gender' => null, 'birth_year' => '1948', 'address' => 'Jl. Soekarno Hatta 319 Po', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sutini', 'gender' => null, 'address' => 'Jl. Soekarno Hatta 319 Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 10, 'child_order' => 10, 'nit' => '1.2.10', 'full_name' => 'Nuriyah', 'gender' => null, 'birth_year' => '1951', 'address' => 'Jl. Sultan Agung 82 Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Shofyan', 'gender' => null, 'address' => 'Jl. Sultan Agung 82 Ponorogo']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.3
                        [
                            'is_biological' => true,
                            'lineage_order' => 3,
                            'child_order' => 3,
                            'nit' => '1.3',
                            'full_name' => 'Syihabur Romli',
                            'gender' => null,
                            'address' => 'Bedi Polorejo Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Marhamah',
                                        'gender' => null,
                                        'address' => 'Bedi Ngunut Babdan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.3.1', 'full_name' => 'Umi Maimunah', 'gender' => null, 'birth_year' => null, 'address' => 'Gambiran Jenangan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Abdul Lathif', 'gender' => null, 'address' => 'Gambiran Ngrupit Jenangan Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.3.2', 'full_name' => "Abdul Mu'id", 'gender' => null, 'birth_year' => '1924', 'address' => 'Jl Kenanga Polorejo Bbdn Po', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Asiyah', 'gender' => null, 'address' => 'Bedi Ngunut Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.3.3', 'full_name' => 'Rupingat', 'gender' => null, 'birth_year' => null, 'address' => 'Bedi Ngunut Babadan Ponorogo', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.3.4', 'full_name' => 'Manshur', 'gender' => null, 'birth_year' => null, 'address' => 'Ngunut Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Masfufah', 'gender' => null, 'address' => 'Ngunut Babadan Poanorogo']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Siis',
                                        'gender' => null,
                                        'address' => 'Bedi Ngunut Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 1, 'nit' => '1.3.5', 'full_name' => 'Wajih', 'gender' => null, 'birth_year' => null, 'address' => 'Ujungpandang / Makasar', 'marriages' => []],
                                    ],
                                ],
                            ],
                        ],
                        // 1.4
                        [
                            'is_biological' => true,
                            'lineage_order' => 4,
                            'child_order' => 4,
                            'nit' => '1.4',
                            'full_name' => 'Jazin Nafsi',
                            'gender' => null,
                            'address' => 'Kebon Kadipaten Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Hasan Puro',
                                        'gender' => null,
                                        'address' => 'Kabon Kadipaten Babadan Po',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.4.1', 'full_name' => 'Rohmat', 'gender' => null, 'birth_year' => null, 'address' => 'Kabon Kadipaten Babadan Po', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.4.2', 'full_name' => 'Siti Wuryan', 'gender' => null, 'birth_year' => '1912', 'address' => 'Cokromenggalan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Kasan Anom', 'gender' => null, 'address' => 'Cokromenggalan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.4.3', 'full_name' => 'Masfungatun', 'gender' => null, 'birth_year' => '1914', 'address' => 'Kadipaten Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "M. Syai'in", 'gender' => null, 'address' => 'Kadipaten babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.4.4', 'full_name' => 'Siti Ruqoyah', 'gender' => null, 'birth_year' => '1915', 'address' => 'Kebon Kadipaten Babadan PO', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Abdul Jabbar', 'gender' => null, 'address' => 'Kebon Kadipaten Babadan PO']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '1.4.5', 'full_name' => 'Moh. Kiswan', 'gender' => null, 'birth_year' => '1918', 'address' => 'Kadipaten Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Robingatun', 'gender' => null, 'address' => 'Kadipaten Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '1.4.6', 'full_name' => 'KH. Moh. Tahmid', 'gender' => null, 'birth_year' => '1920', 'address' => 'Patihan Siman Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mariatun', 'gender' => null, 'address' => 'Patihankidul Siman Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '1.4.7', 'full_name' => 'Prihatin', 'gender' => null, 'birth_year' => '1924', 'address' => 'Mojogadung Siman Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Salamun', 'gender' => null, 'address' => 'Jl. A.Yani Sawuh Siman Po']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.5
                        [
                            'is_biological' => true,
                            'lineage_order' => 5,
                            'child_order' => 5,
                            'nit' => '1.5',
                            'full_name' => 'Sulatun',
                            'gender' => null,
                            'address' => 'Bedi Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'H. Qosim',
                                        'gender' => null,
                                        'address' => 'Bedi Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.5.1', 'full_name' => 'Afandi', 'gender' => null, 'birth_year' => null, 'address' => 'Andongsari Ambulu Jember', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Murtingah', 'gender' => null, 'address' => 'Andongsari Ambulu Jember']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.5.2', 'full_name' => "Mohammad Iqna'", 'gender' => null, 'birth_year' => null, 'address' => 'Bedi Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Andasah', 'gender' => null, 'address' => 'Bedi Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.5.3', 'full_name' => 'Rumdiyar', 'gender' => null, 'birth_year' => null, 'address' => 'Andongsari Ambulu Jember', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Suratun', 'gender' => null, 'address' => 'Watukebo Andongsari Ambulu']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.6
                        [
                            'is_biological' => true,
                            'lineage_order' => 6,
                            'child_order' => 6,
                            'nit' => '1.6',
                            'full_name' => 'Husnun/Mahfud',
                            'gender' => null,
                            'address' => null,
                            'marriages' => [],
                        ],
                        // 1.7
                        [
                            'is_biological' => true,
                            'lineage_order' => 7,
                            'child_order' => 7,
                            'nit' => '1.7',
                            'full_name' => 'Hisnatun',
                            'gender' => null,
                            'address' => 'Prayungan Paju Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Bajuri',
                                        'gender' => null,
                                        'address' => 'Prayungan Paju Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.7.1', 'full_name' => 'Siti Isnatun', 'gender' => null, 'birth_year' => '1901', 'address' => 'Prayungan Paju Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'KH. Siroj', 'gender' => null, 'address' => 'Prayungan Paju Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.7.2', 'full_name' => 'Muslikah (Ilik)', 'gender' => null, 'birth_year' => '1915', 'address' => 'Prayungan Paju Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'KH. Sofwan', 'gender' => null, 'address' => 'Prayungan Paju Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.7.3', 'full_name' => 'H. Anwas', 'gender' => null, 'birth_year' => '1925', 'address' => 'KG.Batu 38 Selangor Malaysia', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Asmah', 'gender' => null, 'address' => 'KG.Batu 38 Selangor Malaysia']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.8
                        [
                            'is_biological' => true,
                            'lineage_order' => 8,
                            'child_order' => 8,
                            'nit' => '1.8',
                            'full_name' => 'Sringatun',
                            'gender' => null,
                            'address' => 'Karangtengah Garu Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'H. Usman',
                                        'gender' => null,
                                        'address' => 'Karangtengah Garu Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.8.1', 'full_name' => 'Rumkanah', 'gender' => null, 'birth_year' => '1912', 'address' => 'Termas Patianrowo Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Alimun', 'gender' => null, 'address' => 'Termas Patinarowo Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.8.2', 'full_name' => 'Rukmini / H. Fatimah', 'gender' => null, 'birth_year' => null, 'address' => 'Sugih Waras Patianrowo Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Marzuqi', 'gender' => null, 'address' => 'Sugihwaras Patianrowo Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.8.3', 'full_name' => 'A. Zamahsyari Ardube', 'gender' => null, 'birth_year' => '1917', 'address' => 'Karang Tengah Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse_nit' => '3.3.4', 'children' => []]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.8.4', 'full_name' => 'Mukri / H. Hasyim', 'gender' => null, 'birth_year' => '1920', 'address' => 'SP.6W/P SP 6 82300 Sengarang Batupahat Johor Darutta\'dhim Malaysia', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Fathimah', 'gender' => null, 'address' => 'SP.6W/P SP 6 82300 Sengarang Batupahat Johor Darutta\'dhim Malaysia']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '1.8.5', 'full_name' => 'Musrifatun', 'gender' => null, 'birth_year' => '1925', 'address' => 'Garu Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Yusuf', 'gender' => null, 'address' => 'Garu Baron Nganjuk Jatim']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '1.8.6', 'full_name' => "Marfu'ah", 'gender' => null, 'birth_year' => '1925', 'address' => 'Karang Tengah Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Misbah', 'gender' => null, 'address' => 'Karangtengah Baron Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 1.9
                        [
                            'is_biological' => true,
                            'lineage_order' => 9,
                            'child_order' => 9,
                            'nit' => '1.9',
                            'full_name' => 'Suci',
                            'gender' => null,
                            'address' => 'Plosorejo Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Mangun Suyoto',
                                        'gender' => null,
                                        'address' => 'Plosorejo Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '1.9.1', 'full_name' => 'Muntihamah', 'gender' => null, 'birth_year' => null, 'address' => 'Manukanlor Tandes Surabaya', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Asy'ari", 'gender' => null, 'address' => 'Manukanlor Tandes Surabaya']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '1.9.2', 'full_name' => 'Ispatin', 'gender' => null, 'birth_year' => '1919', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Supari', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '1.9.3', 'full_name' => "Abdul Mu'ti", 'gender' => null, 'birth_year' => null, 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Supiyani / Semi', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '1.9.4', 'full_name' => 'Sahuri', 'gender' => null, 'birth_year' => '1925', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Supiyah', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        // =========================================================================
        // 2. BANI ZAINAB
        // =========================================================================
        [
            'family_tree_id' => '2',
            'nit' => '2',
            'full_name' => 'ZAINAB',
            'gender' => null,
            'address' => 'Tamanan Babadan Ponorogo',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'H. UMAR',
                        'gender' => null,
                        'address' => 'Tamanan Babadan Ponorogo',
                    ],
                    'children' => [
                        // 2.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '2.1',
                            'full_name' => 'Abu Rozi',
                            'gender' => null,
                            'birth_year' => '1910',
                            'address' => 'Genengan Wilangan Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Supiyah',
                                        'gender' => null,
                                        'address' => 'Sudimoro Wilangan Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.1.1', 'full_name' => 'Sumirah', 'gender' => null, 'birth_year' => '1910', 'address' => 'Sudimoroharjo Wilangan Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Musta'in", 'gender' => null, 'address' => 'Sudimoroharjo Wilangan Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.1.2', 'full_name' => 'Ngadenan', 'gender' => null, 'birth_year' => '1912', 'address' => 'Sudimoroharjo Wilangan Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mainem', 'gender' => null, 'address' => 'Sudimoroharjo Wilangan Nganjuk']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Rusmiati',
                                        'gender' => null,
                                        'address' => 'Sudimoro Wilangan Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 1, 'nit' => '2.1.3', 'full_name' => 'Mukani', 'gender' => null, 'birth_year' => '1910', 'address' => 'Kedung Tengkek Brebek Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ambayin', 'gender' => null, 'address' => 'Kedung Tengkek Brebek Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 2, 'nit' => '2.1.4', 'full_name' => 'Wajikan', 'gender' => null, 'birth_year' => null, 'address' => 'Dukuh Sudimoro Wilangan Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hartimah', 'gender' => null, 'address' => 'Dukuh Sudimoro Wilangan Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 2.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '2.2',
                            'full_name' => 'Abd Rosyid',
                            'gender' => null,
                            'birth_year' => '1922',
                            'address' => 'Mentaos Kertosono Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Umi Saroh',
                                        'gender' => null,
                                        'address' => 'Mentaos Kertosono Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.2.1', 'full_name' => 'Siti Zainatun', 'gender' => null, 'birth_year' => '1922', 'address' => 'Lambang Kuning Kertosono', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'M. Khotib', 'gender' => null, 'address' => 'Lambang Kuning Kertosono']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.2.2', 'full_name' => "Siti Masri'atun", 'gender' => null, 'birth_year' => '1925', 'address' => 'Pilangkenceng Nglawak Kertosono', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Imam Ahmad', 'gender' => null, 'address' => 'Pilangkenceng Nglawak Kertosono']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '2.2.3', 'full_name' => 'Siti Maskanah', 'gender' => null, 'birth_year' => '1927', 'address' => 'Bangsri Kertosono Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Abda'", 'gender' => null, 'address' => 'Bangsri Kertosono Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '2.2.4', 'full_name' => 'Siti Aminah', 'gender' => null, 'birth_year' => '1932', 'address' => 'Mentaos Nglawak Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Amir', 'gender' => null, 'address' => 'Mentaos Nglawak Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '2.2.5', 'full_name' => 'Siti Fathimah', 'gender' => null, 'birth_year' => '1936', 'address' => 'Oro-oro Ombo, T.Anom Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Mahfudh', 'gender' => null, 'address' => 'Oro-oro Ombo, T.Anom Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '2.2.6', 'full_name' => 'K. Masduqi', 'gender' => null, 'birth_year' => '1939', 'address' => 'Mentaos Nglawak Kertosono Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "S. Mu'awanah", 'gender' => null, 'address' => 'Mentaos Nglawak Kertosono Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 2.3
                        [
                            'is_biological' => true,
                            'lineage_order' => 3,
                            'child_order' => 3,
                            'nit' => '2.3',
                            'full_name' => 'Sahlan',
                            'gender' => null,
                            'birth_year' => '1914',
                            'address' => 'Rejosari Darungan Pare Kediri',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Rusminatun',
                                        'gender' => null,
                                        'address' => 'Rejosari Darungan Pare Kediri',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.3.1', 'full_name' => 'Maryam', 'gender' => null, 'birth_year' => '1924', 'address' => 'Ngreno Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ismail', 'gender' => null, 'address' => 'Ngreno Plosoklaten Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.3.2', 'full_name' => 'Aisyah', 'gender' => null, 'birth_year' => '1926', 'address' => 'Pranggang Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mukani', 'gender' => null, 'address' => 'Pranggang Plosoklaten Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '2.3.3', 'full_name' => "Murthosi'ah", 'gender' => null, 'birth_year' => '1928', 'address' => 'Talun Pelem Pare Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Syarbini', 'gender' => null, 'address' => 'Talun Pelem Pare Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '2.3.4', 'full_name' => 'Khusaini', 'gender' => null, 'birth_year' => '1930', 'address' => 'Ngajum Kepanjen Malang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Qomariah', 'gender' => null, 'address' => 'Ngajum Kepanjen Malang']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '2.3.5', 'full_name' => 'Nur Hadi / Sudjono', 'gender' => null, 'birth_year' => '1932', 'address' => 'Jl. Imam Bonjol 61 Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Khamdiyah', 'gender' => null, 'address' => 'Jl. Imam Bonjol 61 Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '2.3.6', 'full_name' => 'Nur Sim', 'gender' => null, 'birth_year' => '1934', 'address' => null, 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '2.3.7', 'full_name' => 'K. Tarmuji', 'gender' => null, 'birth_year' => '1936', 'address' => 'Trisulo Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ponikem', 'gender' => null, 'address' => 'Trisulo Plosoklaten Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 8, 'nit' => '2.3.8', 'full_name' => 'Supadmi', 'gender' => null, 'birth_year' => '1938', 'address' => 'Pranggang Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Samidi', 'gender' => null, 'address' => 'Pranggang Plosoklaten Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 9, 'child_order' => 9, 'nit' => '2.3.9', 'full_name' => 'Qibtiyyah', 'gender' => null, 'birth_year' => '1940', 'address' => null, 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 10, 'child_order' => 10, 'nit' => '2.3.10', 'full_name' => 'Kasmun/Kasmuri', 'gender' => null, 'birth_year' => '1942', 'address' => 'Sumberagung Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Musfi'ah", 'gender' => null, 'address' => 'Sumberagung Plosoklaten Kediri']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 2.4
                        [
                            'is_biological' => true,
                            'lineage_order' => 4,
                            'child_order' => 4,
                            'nit' => '2.4',
                            'full_name' => 'Robingatun',
                            'gender' => null,
                            'birth_year' => '1916',
                            'address' => 'Plalangan Jenangan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Ismail',
                                        'gender' => null,
                                        'address' => 'Plalangan Jenangan Po',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.4.1', 'full_name' => 'Siti Maryam', 'gender' => null, 'birth_year' => '1922', 'address' => 'Plalangan Jenangan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Hasan', 'gender' => null, 'address' => 'Plalangan Jenangan Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.4.2', 'full_name' => 'Siti Kadisah', 'gender' => null, 'birth_year' => '1927', 'address' => 'Plalangan Jenangan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Madiran', 'gender' => null, 'address' => 'Plalangan Jenangan Po']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '2.4.3', 'full_name' => 'Siti Khotijah', 'gender' => null, 'birth_year' => '1930', 'address' => 'Plalangan Jenangan Ponorogo', 'marriages' => []],
                                    ],
                                ],
                            ],
                        ],
                        // 2.5
                        [
                            'is_biological' => true,
                            'lineage_order' => 5,
                            'child_order' => 5,
                            'nit' => '2.5',
                            'full_name' => 'Qusyairi',
                            'gender' => null,
                            'birth_year' => '1887',
                            'address' => 'Paron Gampengrejo Kediri',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Juwariyah',
                                        'gender' => null,
                                        'address' => 'Paron Gampengrejo Kediri',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.5.1', 'full_name' => 'Umi Kalsum', 'gender' => null, 'birth_year' => '1924', 'address' => 'Banjaran II/98 Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'M. Nasir', 'gender' => null, 'address' => 'Banjaran II/98 Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.5.2', 'full_name' => 'Ahmad Fauzan', 'gender' => null, 'birth_year' => '1926', 'address' => 'Banjaran Gc Carik 64 Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Hj Muthi'ah", 'gender' => null, 'address' => 'Banjaran Gc Carik 64 Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '2.5.3', 'full_name' => 'Ahmad Baidlowi', 'gender' => null, 'birth_year' => '1928', 'address' => 'Krokeh sawahan Madiun', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Maunah', 'gender' => null, 'address' => 'Krokeh sawahan Madiun']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '2.5.4', 'full_name' => 'M. Ghufron', 'gender' => null, 'birth_year' => '1930', 'address' => 'Toyoresmi Gampengrejo Kediri', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '2.5.5', 'full_name' => 'Insiyah', 'gender' => null, 'birth_year' => '1936', 'address' => 'Paron Gampengrejo Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ahmad Dahri', 'gender' => null, 'address' => 'Toyoresmi Gampengrejo Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '2.5.6', 'full_name' => 'Abdul Muhaimin', 'gender' => null, 'birth_year' => '1939', 'address' => 'Paron Gampengrejo Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Isbandiyah', 'gender' => null, 'address' => 'Paron Gampengrejo Kediri']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 2.6
                        [
                            'is_biological' => true,
                            'lineage_order' => 6,
                            'child_order' => 6,
                            'nit' => '2.6',
                            'full_name' => 'Raulah',
                            'gender' => null,
                            'birth_year' => '1920',
                            'address' => 'Tegalsari Ngandong Banyuwangi',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Munajat',
                                        'gender' => null,
                                        'address' => 'Tegalsari Ngandong Banyuwangi',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.6.1', 'full_name' => 'Husno', 'gender' => null, 'birth_year' => null, 'address' => 'Tegalsari Ngandong Banyuwangi', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '2.6.2', 'full_name' => 'Insiyah', 'gender' => null, 'birth_year' => null, 'address' => 'Tegalsari Ngandong Banyuwangi', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '2.6.3', 'full_name' => 'Rukyah', 'gender' => null, 'birth_year' => null, 'address' => 'Tegalsari Ngandong Banyuwangi', 'marriages' => []],
                                    ],
                                ],
                            ],
                        ],
                        // 2.7
                        [
                            'is_biological' => true,
                            'lineage_order' => 7,
                            'child_order' => 7,
                            'nit' => '2.7',
                            'full_name' => 'Saubari',
                            'gender' => null,
                            'birth_year' => '1922',
                            'address' => 'Tamanan Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Kadisah',
                                        'gender' => null,
                                        'address' => 'Polorejo Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.7.1', 'full_name' => 'Qomar', 'gender' => null, 'birth_year' => null, 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => []],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Sarmi',
                                        'gender' => null,
                                        'address' => 'Polorejo Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 1, 'nit' => '2.7.2', 'full_name' => 'Jaelani', 'gender' => null, 'birth_year' => '1944', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 2, 'nit' => '2.7.3', 'full_name' => 'Syamsuri', 'gender' => null, 'birth_year' => '1948', 'address' => 'Kepet Dagangan Madiun', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Kamilatun', 'gender' => null, 'address' => 'Kepet Dagangan Madiun']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 3, 'nit' => '2.7.4', 'full_name' => 'Hambali', 'gender' => null, 'birth_year' => null, 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 4, 'nit' => '2.7.5', 'full_name' => 'Siti Khoiriyah', 'gender' => null, 'birth_year' => '1961', 'address' => 'Tamanan Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Kusdi', 'gender' => null, 'address' => 'Tamanan Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 5, 'nit' => '2.7.6', 'full_name' => 'Latif Nur Syamsi', 'gender' => null, 'birth_year' => '1963', 'address' => 'Trisulo Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sumiatun', 'gender' => null, 'address' => 'Trisulo Plosoklaten Kediri']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 2.8
                        [
                            'is_biological' => true,
                            'lineage_order' => 8,
                            'child_order' => 8,
                            'nit' => '2.8',
                            'full_name' => 'Hayat',
                            'gender' => null,
                            'birth_year' => '1924',
                            'address' => 'Tamanan Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Robiah',
                                        'gender' => null,
                                        'address' => 'Polorejo Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '2.8.1', 'full_name' => 'Siti Fathonah', 'gender' => null, 'birth_year' => '1952', 'address' => 'Semanding Jenangan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mukhtar', 'gender' => null, 'address' => 'Semanding Jenangan Ponorogo']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Hj. Maimunah',
                                        'gender' => null,
                                        'address' => 'Polorejo Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 1, 'nit' => '2.8.2', 'full_name' => 'Drs. H. Syamsudin Abd', 'gender' => null, 'birth_year' => '1957', 'address' => 'Pojok Mojoroto Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Tuty S, SH', 'gender' => null, 'address' => 'Pojok Mojoroto Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 2, 'nit' => '2.8.3', 'full_name' => 'Imam Suhadi', 'gender' => null, 'birth_year' => '1964', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'S. Juhariyah', 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        // =========================================================================
        // 3. BANI MARJIYAH
        // =========================================================================
        [
            'family_tree_id' => '3',
            'nit' => '3',
            'full_name' => 'MARJIYAH',
            'gender' => null,
            'address' => 'Plosorejo Baron Nganjuk',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'KH. IMAM FAQIH',
                        'gender' => null,
                        'address' => 'Plosorejo Baron Nganjuk',
                    ],
                    'children' => [
                        // 3.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '3.1',
                            'full_name' => 'Hj Hindun',
                            'gender' => null,
                            'birth_year' => '1891',
                            'address' => 'Sambirobyong Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'KH. Khusnindar',
                                        'gender' => null,
                                        'address' => 'Sambirobyong Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '3.1.1', 'full_name' => 'K.M. Marzuqi', 'gender' => null, 'birth_year' => '1909', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Maryam', 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '3.1.2', 'full_name' => 'Juwariyah', 'gender' => null, 'birth_year' => '1912', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '3.1.3', 'full_name' => 'Taftazani', 'gender' => null, 'birth_year' => '1914', 'address' => 'Kunti Puwoasri Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Zahro', 'gender' => null, 'address' => 'Kunti Puwoasri Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '3.1.4', 'full_name' => 'Muthmainnah', 'gender' => null, 'birth_year' => '1917', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "M. Ruba'i", 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '3.1.5', 'full_name' => 'Mahfudh', 'gender' => null, 'birth_year' => '1920', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '3.1.6', 'full_name' => 'K.H. Dimyathi', 'gender' => null, 'birth_year' => '1923', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mudawamah', 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '3.1.7', 'full_name' => 'Binti Sholihah', 'gender' => null, 'birth_year' => '1926', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Masruhin', 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 8, 'nit' => '3.1.8', 'full_name' => 'KH. Syamhudi', 'gender' => null, 'birth_year' => '1929', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Kuni Masruhiyati', 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 9, 'child_order' => 9, 'nit' => '3.1.9', 'full_name' => 'K. Jamhuri', 'gender' => null, 'birth_year' => '1932', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Durotul Maknunah', 'gender' => null, 'address' => 'Sambirobyong Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 10, 'child_order' => 10, 'nit' => '3.1.10', 'full_name' => 'K.H. Zainuri', 'gender' => null, 'birth_year' => '1935', 'address' => 'Sambirobyong Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mahmudah', 'gender' => null, 'address' => 'Sambirobyong baron nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 11, 'child_order' => 11, 'nit' => '3.1.11', 'full_name' => 'Hj. Siti Shofiyah', 'gender' => null, 'birth_year' => '1938', 'address' => 'Pandanarum Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'KH. Badri Cholil', 'gender' => null, 'address' => 'Pandanarum Baron Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 3.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '3.2',
                            'full_name' => 'Dahlan',
                            'gender' => null,
                            'address' => 'Wafat di Makah',
                            'marriages' => [],
                        ],
                        // 3.3
                        [
                            'is_biological' => true,
                            'lineage_order' => 3,
                            'child_order' => 3,
                            'nit' => '3.3',
                            'full_name' => 'Maimunah',
                            'gender' => null,
                            'birth_year' => '1901',
                            'address' => 'Plosorejo Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'K. Sulaiman',
                                        'gender' => null,
                                        'address' => 'Plosorejo Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '3.3.1', 'full_name' => 'M. Kholil', 'gender' => null, 'birth_year' => '1917', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Umi Lathifah', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'KH. Basuni',
                                        'gender' => null,
                                        'address' => 'Plosorejo Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 1, 'nit' => '3.3.2', 'full_name' => 'Hafshoh', 'gender' => null, 'birth_year' => '1926', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'K. Munajat', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 2, 'nit' => '3.3.3', 'full_name' => 'Umi Hasanah', 'gender' => null, 'birth_year' => '1929', 'address' => 'Brangkal Perak Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Djazuli', 'gender' => null, 'address' => 'Brangkal Perak Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 3, 'nit' => '3.3.4', 'full_name' => "Muthi'ah", 'gender' => null, 'birth_year' => '1932', 'address' => 'Karangtengah Baron Nganjuk', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 4, 'nit' => '3.3.5', 'full_name' => 'Hayatun', 'gender' => null, 'birth_year' => '1934', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'K. Sholih', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 5, 'nit' => '3.3.6', 'full_name' => 'M. Khozin', 'gender' => null, 'birth_year' => '1936', 'address' => 'Plosorejo Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Miftahur Roifah', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 6, 'nit' => '3.3.7', 'full_name' => 'Siti Aminah', 'gender' => null, 'birth_year' => '1940', 'address' => 'Canggu, Pare, Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'K. Badri', 'gender' => null, 'address' => 'Canggu Pare Kediri']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 3.4
                        [
                            'is_biological' => true,
                            'lineage_order' => 4,
                            'child_order' => 4,
                            'nit' => '3.4',
                            'full_name' => 'KH Zainudin',
                            'gender' => null,
                            'birth_year' => '1904',
                            'address' => 'Plosorejo Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse_nit' => '6.9',
                                    'children' => [
                                        [
                                            'is_biological' => true,
                                            'lineage_order' => 1,
                                            'child_order' => 1,
                                            'nit' => '3.4.1',
                                            'nit_aliases' => [['nit' => '6.9.1']],
                                            'full_name' => 'K. Drs Moh. Arif Zain',
                                            'gender' => null,
                                            'birth_year' => '1940',
                                            'address' => 'Plosorejo Baron Nganjuk',
                                            'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mahmudah', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]],
                                        ],
                                        [
                                            'is_biological' => true,
                                            'lineage_order' => 2,
                                            'child_order' => 2,
                                            'nit' => '3.4.2',
                                            'nit_aliases' => [['nit' => '6.9.2']],
                                            'full_name' => 'Siti Fathimah',
                                            'gender' => null,
                                            'birth_year' => '1943',
                                            'address' => 'Plosorejo Baron Nganjuk',
                                            'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'A. Hamid', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]],
                                        ],
                                        [
                                            'is_biological' => true,
                                            'lineage_order' => 3,
                                            'child_order' => 3,
                                            'nit' => '3.4.3',
                                            'nit_aliases' => [['nit' => '6.9.3']],
                                            'full_name' => 'H. Faqih / Imam Nawawi',
                                            'gender' => null,
                                            'birth_year' => '1947',
                                            'address' => 'Plosorejo Baron Nganjuk',
                                            'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Binti Mu'allifah", 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]],
                                        ],
                                        [
                                            'is_biological' => true,
                                            'lineage_order' => 4,
                                            'child_order' => 4,
                                            'nit' => '3.4.4',
                                            'nit_aliases' => [['nit' => '6.9.4']],
                                            'full_name' => 'M. Makmun',
                                            'gender' => null,
                                            'birth_year' => '1959',
                                            'address' => 'Plosorejo Baron Nganjuk',
                                            'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Nur Azizah', 'gender' => null, 'address' => 'Plosorejo Baron Nganjuk']]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        // 3.5
                        [
                            'is_biological' => true,
                            'lineage_order' => 5,
                            'child_order' => 5,
                            'nit' => '3.5',
                            'full_name' => 'Umi Hayati',
                            'gender' => null,
                            'birth_year' => '1907',
                            'address' => 'Klurahan Ngronggot Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'KH. Afandi',
                                        'gender' => null,
                                        'address' => 'Klurahan Ngronggot Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '3.5.1', 'full_name' => 'H.M. Anwar', 'gender' => null, 'birth_year' => '1926', 'address' => 'Mojoagung Prambon Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Nur Wasiah', 'gender' => null, 'address' => 'Mojoagung Prambon Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '3.5.2', 'full_name' => 'Muslihah', 'gender' => null, 'birth_year' => '1929', 'address' => 'Purworejo Karangpakis, Purwoasri Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. M. Hasyim', 'gender' => null, 'address' => 'Purworejo Karangpakis, Purwoasri Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '3.5.3', 'full_name' => 'KH. Ali Imron', 'gender' => null, 'birth_year' => '1932', 'address' => 'Klurahan Ngronggot Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Zahro / Fathimah', 'gender' => null, 'address' => 'Klurahan Ngronggot Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '3.5.4', 'full_name' => 'A. Khudlori', 'gender' => null, 'birth_year' => '1935', 'address' => 'Klurahan Ngronggot Nganjuk', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '3.5.5', 'full_name' => 'Maesaroh', 'gender' => null, 'birth_year' => '1938', 'address' => 'Klurahan Ngronggot Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Adro'i", 'gender' => null, 'address' => 'Klurahan Ngronggot Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '3.5.6', 'full_name' => 'H.A. Shonhaji', 'gender' => null, 'birth_year' => '1941', 'address' => 'Juwet Ngronggot Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Zainab', 'gender' => null, 'address' => 'Juwet Ngronggot Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '3.5.7', 'full_name' => 'Hj. Siti Hajar', 'gender' => null, 'birth_year' => '1940', 'address' => 'Sugihwaras Prambon Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Abdul Aziz', 'gender' => null, 'address' => 'Sugihwaras Prambon Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 8, 'nit' => '3.5.8', 'full_name' => 'H. Abi Dzarrin', 'gender' => null, 'birth_year' => '1944', 'address' => 'Klurahan Ngronggot Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Munawaroh', 'gender' => null, 'address' => 'Klurahan Ngronggot Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 9, 'child_order' => 9, 'nit' => '3.5.9', 'full_name' => 'H.M. Anas', 'gender' => null, 'birth_year' => '1949', 'address' => 'Jabon Drenges Kertosono Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Shofiyah', 'gender' => null, 'address' => 'Jabon Drenges Kertosono Ngk']]]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        // =========================================================================
        // 4. BANI RIDLWAN
        // =========================================================================
        [
            'family_tree_id' => '4',
            'nit' => '4',
            'full_name' => 'RIDLWAN',
            'gender' => null,
            'address' => 'Bakalan Babadan Ponorogo',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'TASLIMATUN',
                        'gender' => null,
                        'address' => 'Bakalan Babadan Ponorogo',
                    ],
                    'children' => [
                        // 4.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '4.1',
                            'full_name' => 'M. Adnan',
                            'gender' => null,
                            'address' => 'Bakalan Polorejo Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Miryati',
                                        'gender' => null,
                                        'address' => 'Bakalan Polorejo Babadan Po',
                                    ],
                                    'children' => [],
                                ],
                            ],
                        ],
                        // 4.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '4.2',
                            'full_name' => 'KH Asyhuri',
                            'gender' => null,
                            'birth_year' => '1912',
                            'address' => 'Bakalan Polorejo Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Hj. Siti Rodjikah',
                                        'gender' => null,
                                        'address' => 'Bakalan Babadan, Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '4.2.1', 'full_name' => 'Wafiroh', 'gender' => null, 'birth_year' => '1951', 'address' => 'Japan Babadan, Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Maftuh', 'gender' => null, 'address' => 'Jl Sukowati 01 Japan Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '4.2.2', 'full_name' => 'KH Drs. Muhaimin, MM', 'gender' => null, 'birth_year' => '1953', 'address' => 'Kedurus, Surabaya', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Khofsoh', 'gender' => null, 'address' => 'Kedurus Sawah Gede III / 33 Sby']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '4.2.3', 'full_name' => "Drs. Ach. Sjafi'i, SH, Msi", 'gender' => null, 'birth_year' => '1958', 'address' => 'Semolowaru, Sukolilo, Surabaya', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Nunuk Mamlu'atun Ni'mah ,SE", 'gender' => null, 'address' => 'Semolowaru, Sukolilo, Surabaya']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '4.2.4', 'full_name' => 'Dra. Siti Maemunah', 'gender' => null, 'birth_year' => '1960', 'address' => 'Bakalan Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ahmad Nuzul,S.Pd', 'gender' => null, 'address' => 'Bakalan Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '4.2.5', 'full_name' => 'Noor Azizah, BA', 'gender' => null, 'birth_year' => '1963', 'address' => 'Bakalan Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Teguh Wahyu I.', 'gender' => null, 'address' => 'Bakalan Babadan Ponorogo']]]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        // =========================================================================
        // 5. BANI SUDJINAH
        // =========================================================================
        [
            'family_tree_id' => '5',
            'nit' => '5',
            'full_name' => 'SUJINAH',
            'gender' => null,
            'address' => 'Wonosari Tanjunganom Nganjuk',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'AHMAD',
                        'gender' => null,
                        'address' => 'Wonosari Tanjunganom Nganjuk',
                    ],
                    'children' => [
                        // 5.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '5.1',
                            'full_name' => 'Imam Sadzali',
                            'gender' => null,
                            'address' => 'Wonosari Tanjunganom Nganjuk',
                            'marriages' => [],
                        ],
                        // 5.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '5.2',
                            'full_name' => 'Siti Aminah',
                            'gender' => null,
                            'address' => 'Wonosari Tanjunganom Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Khozin',
                                        'gender' => null,
                                        'address' => 'Wonosari, Sumberkepuh, Tanjunganom, Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '5.2.1', 'full_name' => 'Ahmad Baidlowi', 'gender' => null, 'birth_year' => '1923', 'address' => 'Wonosari Tanjunganom Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Umi Kalsum', 'gender' => null, 'address' => 'Wonosari Tanjunganom Ngjk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '5.2.2', 'full_name' => 'Jauhar Musthofa', 'gender' => null, 'birth_year' => '1925', 'address' => 'Waung Sonoageng Prambon', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hajrul Ummah', 'gender' => null, 'address' => 'Waung Prambon Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '5.2.3', 'full_name' => 'Mabruroh', 'gender' => null, 'birth_year' => '1934', 'address' => 'Wonosari Sumberkepuh Tanjunganom Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "M. Mu'thi", 'gender' => null, 'address' => 'Wonosari Sumberkepuh Tanjunganom Ngjk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '5.2.4', 'full_name' => 'Mubasyaroh', 'gender' => null, 'birth_year' => '1940', 'address' => 'Wonosari Tanjunganom Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Bajuri', 'gender' => null, 'address' => 'Wonosari Tanjunganom Nganjk']]]],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        // =========================================================================
        // 6. BANI SYARIFAH
        // =========================================================================
        [
            'family_tree_id' => '6',
            'nit' => '6',
            'full_name' => 'SYARIFAH',
            'gender' => null,
            'address' => 'Bedi Babadan Ponorogo',
            'birth_year' => null,
            'marriages' => [
                [
                    'marriage_order' => 1,
                    'member_role' => null,
                    'spouse_role' => null,
                    'spouse' => [
                        'full_name' => 'IMAM ROZI',
                        'gender' => null,
                        'address' => 'Bedi Polorejo Babadan Ponorogo',
                    ],
                    'children' => [
                        // 6.1
                        [
                            'is_biological' => true,
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'nit' => '6.1',
                            'full_name' => 'Hj Siti Khodijah',
                            'gender' => null,
                            'birth_year' => '1980',
                            'address' => 'Koripan Bungkal Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'KH Husen',
                                        'gender' => null,
                                        'address' => 'Koripan Bungkal Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.1.1', 'full_name' => 'Siti Rohmah', 'gender' => null, 'birth_year' => null, 'address' => 'Koripan Bungkal Ponorogo', 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.1.2', 'full_name' => 'Siti Barokah', 'gender' => null, 'birth_year' => null, 'address' => 'Koripan Bungkal Ponorogo', 'marriages' => []],
                                    ],
                                ],
                            ],
                        ],
                        // 6.2
                        [
                            'is_biological' => true,
                            'lineage_order' => 2,
                            'child_order' => 2,
                            'nit' => '6.2',
                            'full_name' => 'Aisyah',
                            'gender' => null,
                            'address' => 'Bangsongan Pagu Kediri',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Bajuri',
                                        'gender' => null,
                                        'address' => 'Bangsongan Kayen Kidul Kdr',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.2.1', 'full_name' => 'KH. Ahmad Sholih', 'gender' => null, 'birth_year' => '1923', 'address' => 'Wareng Beran Ngawi', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Hasanah & Khumaidatun Nafi'ah", 'gender' => null, 'address' => 'Wareng Beran Ngawi']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.2.2', 'full_name' => 'Siti Maimunah', 'gender' => null, 'birth_year' => '1925', 'address' => 'Tiron Bungkal Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Sayuthi', 'gender' => null, 'address' => 'Tiron Bungkal Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.2.3', 'full_name' => 'Istamar', 'gender' => null, 'birth_year' => '1927', 'address' => 'Kunti Mranggen Purwoasri Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Dahlan', 'gender' => null, 'address' => 'Kunti Mranggen Purwoasri Kdr']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Ali Musthofa',
                                        'gender' => null,
                                        'address' => 'Bangsongan Kayen Kidul Kdr',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 1, 'nit' => '6.2.4', 'full_name' => 'H. Ahmad Saerozi Djojo Pranoto', 'gender' => null, 'birth_year' => '1938', 'address' => 'Bangsongan Kayen Kidul Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Siti Muthi'ah", 'gender' => null, 'address' => 'Bangsongan Kayen Kidul Kdr']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 2, 'nit' => '6.2.5', 'full_name' => 'Abdul Muhith', 'gender' => null, 'birth_year' => '1942', 'address' => 'Bangsongan Kayen Kidul Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Umi Salamah', 'gender' => null, 'address' => 'Bangsongan Kayen Kidul Kdr']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 3, 'nit' => '6.2.6', 'full_name' => 'Hj. Siti Mahsunah', 'gender' => null, 'birth_year' => '1947', 'address' => 'Jl. Maleo Gg. Masjid No. 86 Madiun', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'KH. Mulaibari, SH', 'gender' => null, 'address' => 'Jl. Maleo Gg. Masjid No. 86 Madiun']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.3
                        [
                            'is_biological' => true,
                            'lineage_order' => 3,
                            'child_order' => 3,
                            'nit' => '6.3',
                            'full_name' => 'Dewi Sri Banun',
                            'gender' => null,
                            'address' => 'Bancer Paju Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Abdullah',
                                        'gender' => null,
                                        'address' => 'Santren Paju Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.3.1', 'full_name' => 'Abdulloh', 'gender' => null, 'birth_year' => '1926', 'address' => 'Rejosari Sumobito Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Lailatin', 'gender' => null, 'address' => 'Rejosari Sumobito Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.3.2', 'full_name' => 'Syuhud', 'gender' => null, 'birth_year' => '1928', 'address' => 'Gondanglegi Prambon Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Nikayah', 'gender' => null, 'address' => 'Gondanglegi Prambon Ngjk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.3.3', 'full_name' => 'Siti Rukayah', 'gender' => null, 'birth_year' => '1930', 'address' => 'Santren Paju Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Imam Bajuri', 'gender' => null, 'address' => 'Santren Paju Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '6.3.4', 'full_name' => 'Lukman', 'gender' => null, 'birth_year' => '1932', 'address' => 'Santren Paju Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Rodliyah', 'gender' => null, 'address' => 'Santren Paju Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '6.3.5', 'full_name' => 'Suyati', 'gender' => null, 'birth_year' => '1937', 'address' => 'Munggur Tempuran Paron Ngawi', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hasbulloh', 'gender' => null, 'address' => 'Munggur Tempuran Paron Ngawi']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.4
                        [
                            'is_biological' => true,
                            'lineage_order' => 4,
                            'child_order' => 4,
                            'nit' => '6.4',
                            'full_name' => 'Agus Damanhuri',
                            'gender' => null,
                            'birth_year' => '1906',
                            'address' => 'Gupolo Babadan Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Rufiat',
                                        'gender' => null,
                                        'address' => 'Bedi Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.4.1', 'full_name' => 'Maskanah / Hasanah', 'gender' => null, 'birth_year' => '1931', 'address' => 'Bedi Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Sholih', 'gender' => null, 'address' => 'Bedi Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.4.2', 'full_name' => 'Darojatin', 'gender' => null, 'birth_year' => null, 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Moh. Ahsan', 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.4.3', 'full_name' => 'Hamim Hambali', 'gender' => null, 'birth_year' => '1942', 'address' => 'Bedi Polorejo Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sri Wahyuni', 'gender' => null, 'address' => 'Bedi Polorejo Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '6.4.4', 'full_name' => 'Ihsanuddin', 'gender' => null, 'birth_year' => '1937', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sumini', 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Shinto',
                                        'gender' => null,
                                        'address' => 'Polorejo Babadan Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 1, 'nit' => '6.4.5', 'full_name' => 'Moh. Harun', 'gender' => null, 'birth_year' => '1960', 'address' => 'Kelayan Selatan Banjarmasin', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Harni', 'gender' => null, 'address' => 'Banjar masih']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 2, 'nit' => '6.4.6', 'full_name' => 'Moh. Hasyim', 'gender' => null, 'birth_year' => '1963', 'address' => 'Gupolo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Sriyah', 'gender' => null, 'address' => 'Gupolo Babadan Ponoeogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 3, 'nit' => '6.4.7', 'full_name' => 'Ahmad Nashori', 'gender' => null, 'birth_year' => '1970', 'address' => 'Banjarmasin', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Misrayah Rohwati', 'gender' => null, 'address' => 'Banjarmasin']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 4, 'nit' => '6.4.8', 'full_name' => 'Niswatul Sholihah', 'gender' => null, 'birth_year' => '1972', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Khoirul Anam', 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 9, 'child_order' => 5, 'nit' => '6.4.9', 'full_name' => 'Ahmad Syaikhuddin', 'gender' => null, 'birth_year' => '1975', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Endang Mutiarsih', 'gender' => null, 'address' => 'Polorejo']]]],
                                        ['is_biological' => true, 'lineage_order' => 10, 'child_order' => 6, 'nit' => '6.4.10', 'full_name' => "Ni'matuz Zuhro", 'gender' => null, 'birth_year' => '1978', 'address' => 'Kauman Gurah Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Ihwanul Kirom EN', 'gender' => null, 'address' => 'Kauman Gurah Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 11, 'child_order' => 7, 'nit' => '6.4.11', 'full_name' => 'Burhanuddin', 'gender' => null, 'birth_year' => '1982', 'address' => 'Polorejo Babadan Popnorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Rulia', 'gender' => null, 'address' => 'Polorejo Babadan Popnorogo']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.5
                        [
                            'is_biological' => true,
                            'lineage_order' => 5,
                            'child_order' => 5,
                            'nit' => '6.5',
                            'full_name' => 'Hj Siti fatimah',
                            'gender' => null,
                            'address' => 'Serag Pulung Ponorogo',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Abd Hamid',
                                        'gender' => null,
                                        'address' => 'Serag Pulung Ponorogo',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.5.1', 'full_name' => 'H. Moh. Thoha', 'gender' => null, 'birth_year' => '1932', 'address' => 'Serag Pulung Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'St Aminah', 'gender' => null, 'address' => 'Serag Pulung Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.5.2', 'full_name' => 'Siti Zaenab', 'gender' => null, 'birth_year' => '1935', 'address' => 'Serag Pulung Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'KH Sarmad Basori', 'gender' => null, 'address' => 'Serag Pulung Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.5.3', 'full_name' => 'Siti Halimah', 'gender' => null, 'birth_year' => '1940', 'address' => 'Polorejo Babadan Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Matsupi', 'gender' => null, 'address' => 'Polorejo Babadan Ponorogo']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '6.5.4', 'full_name' => 'Siti Aminah', 'gender' => null, 'birth_year' => '1945', 'address' => 'Dk.Sidorejo Japan Babadan', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Suparlan', 'gender' => null, 'address' => 'Dk.Sidorejo Japan Babadan']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '6.5.5', 'full_name' => 'Siti Maryam', 'gender' => null, 'birth_year' => '1947', 'address' => 'Serag Pulung Ponorogo', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Imam Rohmat', 'gender' => null, 'address' => 'Poonorgo']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.6
                        [
                            'is_biological' => true,
                            'lineage_order' => 6,
                            'child_order' => 6,
                            'nit' => '6.6',
                            'full_name' => 'Mardliyah',
                            'gender' => null,
                            'birth_year' => '1913',
                            'address' => 'Catak Gayam Mojowarno Jombang',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Mohammad Syahid',
                                        'gender' => null,
                                        'address' => 'Pandanarum, Kemlokolegi, Baron, Nganjuk Jatim',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.6.1', 'full_name' => 'Hj. Juwariyah', 'gender' => null, 'birth_year' => '1930', 'address' => 'Klinter RT 01/02, Kertosono Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Umar', 'gender' => null, 'address' => 'Klinter RT 01/02, Kertosono Nganjuk Jatim']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.6.2', 'full_name' => 'H. Hasan Bishri', 'gender' => null, 'birth_year' => '1937', 'address' => 'Pandanarum Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Malikatur Budur', 'gender' => null, 'address' => 'Pandanarum Baron Nganjuk']]]],
                                    ],
                                ],
                                [
                                    'marriage_order' => 2,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'KH. Hisyam',
                                        'gender' => null,
                                        'address' => 'Catak Gayam Mojowarno Jmb',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 1, 'nit' => '6.6.3', 'full_name' => 'Hj. Binti Budrin', 'gender' => null, 'birth_year' => '1947', 'address' => 'Catakgayam Selatan, Mojowarno, Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "HM. Syafi'i", 'gender' => null, 'address' => 'Catakgayam Selatan, Mojowarno, Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 2, 'nit' => '6.6.4', 'full_name' => 'Hj. Fulanatin', 'gender' => null, 'birth_year' => '1950', 'address' => 'Tegalarum Kertosono Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Imam Hambali', 'gender' => null, 'address' => 'Tegalarum Kertosono Ngjk']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 3, 'nit' => '6.6.5', 'full_name' => 'H. Hilaluddin', 'gender' => null, 'birth_year' => '1953', 'address' => 'Catak Gayam Selatan Mojowarno Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. S, Inayah', 'gender' => null, 'address' => 'Catak Gayam Mojowarno Jmb']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 4, 'nit' => '6.6.6', 'full_name' => 'Hj. Siti Zahrotun', 'gender' => null, 'birth_year' => '1955', 'address' => 'Catakgayam Mojowarno Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Khotibul Umam', 'gender' => null, 'address' => 'Catakgayam Mojowarno Jombang']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.7
                        [
                            'is_biological' => true,
                            'lineage_order' => 7,
                            'child_order' => 7,
                            'nit' => '6.7',
                            'full_name' => 'Muthoharoh',
                            'gender' => null,
                            'birth_year' => '1933',
                            'address' => 'Dayu Puroasri Kediri',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => "Ma'shum",
                                        'gender' => null,
                                        'address' => 'Dayu Purwoasri Kediri',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.7.1', 'full_name' => 'KH. A. Dimyathi M.', 'gender' => null, 'birth_year' => '1933', 'address' => 'Jajar Peterongan Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Makhromah', 'gender' => null, 'address' => 'Jajar Peterongan Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.7.2', 'full_name' => 'K. Abdul Hamid', 'gender' => null, 'birth_year' => '1937', 'address' => 'Jajar Peterongan Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Hj. Mukarromah', 'gender' => null, 'address' => 'Jajar Peterongan Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.7.3', 'full_name' => 'Siti Bandiyah', 'gender' => null, 'birth_year' => '1940', 'address' => 'Babadan Kunjang Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Imam Dzurriyat', 'gender' => null, 'address' => 'Babadan Kunjang Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '6.7.4', 'full_name' => 'Hj. Siti Fathimah', 'gender' => null, 'birth_year' => '1943', 'address' => 'Kalasan Plosoklaten Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'H. Abdulloh S', 'gender' => null, 'address' => 'Kalasan Plosoklaten Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '6.7.5', 'full_name' => 'M. Habib', 'gender' => null, 'birth_year' => '1946', 'address' => null, 'marriages' => []],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '6.7.6', 'full_name' => "Siti Marfu'ah", 'gender' => null, 'birth_year' => '1946', 'address' => 'Dayu Purwoasri Kediri', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => "Kyai. Ma'shum", 'gender' => null, 'address' => 'Dayu Purwoasri Kediri']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '6.7.7', 'full_name' => 'Hj. Siti Mudrikah', 'gender' => null, 'birth_year' => '1949', 'address' => 'Banjarsari BandarKedungmulyo Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Khoirul Anam', 'gender' => null, 'address' => 'Banjarsari Kedungmulyo Jmb']]]],
                                        ['is_biological' => true, 'lineage_order' => 8, 'child_order' => 8, 'nit' => '6.7.8', 'full_name' => 'KH. A. Nur Shodiq M', 'gender' => null, 'birth_year' => '1951', 'address' => 'Kauman Utara I / 18.A Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Dra. Hj. Aisyah M', 'gender' => null, 'address' => 'Kauman Utara I / 18.A Jmb']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.8
                        [
                            'is_biological' => true,
                            'lineage_order' => 8,
                            'child_order' => 8,
                            'nit' => '6.8',
                            'full_name' => 'Sofiyatun',
                            'gender' => null,
                            'birth_year' => '1935',
                            'address' => 'Pandanarum Baron Nganjuk',
                            'marriages' => [
                                [
                                    'marriage_order' => 1,
                                    'member_role' => null,
                                    'spouse_role' => null,
                                    'spouse' => [
                                        'full_name' => 'Yusuf',
                                        'gender' => null,
                                        'address' => 'Pandanarum Baron Nganjuk',
                                    ],
                                    'children' => [
                                        ['is_biological' => true, 'lineage_order' => 1, 'child_order' => 1, 'nit' => '6.8.1', 'full_name' => 'Syamsuddin', 'gender' => null, 'birth_year' => '1935', 'address' => 'Pandanarum Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Mariyat', 'gender' => null, 'address' => 'Pandanarum Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 2, 'child_order' => 2, 'nit' => '6.8.2', 'full_name' => 'Thoyyifur', 'gender' => null, 'birth_year' => '1945', 'address' => 'Pandanarum Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Siti Fathimah', 'gender' => null, 'address' => 'Pandanarum Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 3, 'child_order' => 3, 'nit' => '6.8.3', 'full_name' => 'Ibnu Hajar', 'gender' => null, 'birth_year' => '1948', 'address' => 'Pandanarum Baron Nganjuk', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Umi Qonitin', 'gender' => null, 'address' => 'Pandanarum Baron Nganjuk']]]],
                                        ['is_biological' => true, 'lineage_order' => 4, 'child_order' => 4, 'nit' => '6.8.4', 'full_name' => 'Badriyah', 'gender' => null, 'birth_year' => '1953', 'address' => 'Tambakberas Jombang', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Masyhuri', 'gender' => null, 'address' => 'Tambakberas Jombang']]]],
                                        ['is_biological' => true, 'lineage_order' => 5, 'child_order' => 5, 'nit' => '6.8.5', 'full_name' => 'Ahmad Junaidi', 'gender' => null, 'birth_year' => '1953', 'address' => 'Sumatera', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Musyarrofah', 'gender' => null, 'address' => 'Sumatera']]]],
                                        ['is_biological' => true, 'lineage_order' => 6, 'child_order' => 6, 'nit' => '6.8.6', 'full_name' => 'Jauharul Musthofa', 'gender' => null, 'birth_year' => '1956', 'address' => 'Kertosono', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'Mudawamah', 'gender' => null, 'address' => 'Kertosono']]]],
                                        ['is_biological' => true, 'lineage_order' => 7, 'child_order' => 7, 'nit' => '6.8.7', 'full_name' => 'Syamsiatin', 'gender' => null, 'birth_year' => '1958', 'address' => 'Karangtengah Prambon NGK', 'marriages' => [['marriage_order' => 1, 'member_role' => null, 'spouse_role' => null, 'spouse' => ['full_name' => 'M. Shobirin', 'gender' => null, 'address' => 'Prambon Nganjuk']]]],
                                    ],
                                ],
                            ],
                        ],
                        // 6.9
                        [
                            'is_biological' => true,
                            'lineage_order' => 9,
                            'child_order' => 9,
                            'nit' => '6.9',
                            'full_name' => 'Aisyah/Hj Zainab',
                            'gender' => null,
                            'birth_year' => '1940',
                            'address' => 'Plosorejo Baron Nganjuk',
                            'marriages' => [],
                        ],
                    ],
                ],
            ],
        ],
    ],
];
