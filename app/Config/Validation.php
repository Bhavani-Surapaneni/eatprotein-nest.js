<?php

namespace Config;

use CodeIgniter\Validation\CreditCardRules;
use CodeIgniter\Validation\FileRules;
use CodeIgniter\Validation\FormatRules;
use CodeIgniter\Validation\Rules;

class Validation
{
	//--------------------------------------------------------------------
	// Setup
	//--------------------------------------------------------------------

	/**
	 * Stores the classes that contain the
	 * rules that are available.
	 *
	 * @var string[]
	 */
	public $ruleSets = [
		Rules::class,
		FormatRules::class,
		FileRules::class,
		CreditCardRules::class,
	];

	/**
	 * Specifies the views that are used to display the
	 * errors.
	 *
	 * @var array<string, string>
	 */
	public $templates = [
		'list'   => 'CodeIgniter\Validation\Views\list',
		'single' => 'CodeIgniter\Validation\Views\single',
	];
	
	
	 public $signup = [
        'name' => [
            'rules'  => 'required|min_length[2]',
            'errors' => [
                'required' => 'Invalid User Name.',
                'min_length' => 'Name is too short' 
            ]
        ],
        'password'    => [
            'rules'  => 'required|min_length[6]',
            'errors' => [
                'password' => 'Please check the Password field. It does not appear to be valid.'
            ]
        ],'email'    => [
            'rules'  => 'required|min_length[6]|max_length[50]|valid_email|is_unique[user.email]',
            'errors' => [
                 'is_unique' => 'Sorry. That email has already been taken. Please choose another.',
                'valid_email' => 'Invalid eMail ID'
            ]
        ],
        'phone'    => [
            'rules'  => 'required|min_length[10]|max_length[10]|is_unique[user.phone]',//|is_unique[user.phone]
            'errors' => [
                'required' => 'Invalid Phone.',
                'min_length' => 'Phone Number is too short',
                'is_unique' => 'Sorry. That mobile has already been taken. Please choose another.'
            ]
        ],
        'role_id'    => [
            'rules'  => 'required',
            'errors' => [
                'valid_email' => 'Role not assigned.'
            ]
        ],'status'    => [
            'rules'  => 'required',
            'errors' => [
                'valid_email' => 'Please check the Email field. It does not appear to be valid.'
            ]
        ],
    ];
    
     public $organization = [
        'userId' => [
            'rules'  => 'required|is_unique[organization_details.user_id]',
            'errors' => [
                'required' => 'Invalid  UserId',
                'min_length' => 'Name is too short' 
            ]
        ],
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[organization_details.name]',
            'errors' => [
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
            ]
        ],
        'description'    => [
            'rules'  => 'required|min_length[2]',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
    ];
    
    
     public $organizationMap = [
        'orgId' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid  UserId'
            ]
        ],
        'mappedOrgId' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid  Name.'
            ]
        ],
       
    ];
    
    
    public $service = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[p_service.name]',
            'errors' => [
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
            ]
        ],
        'description'    => [
            'rules'  => 'required|min_length[10]',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
    ];
    
      public $banner = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[banner.name]',
            'errors' => [
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
            ]
        ],
        'description'    => [
            'rules'  => 'required|min_length[10]',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
    ];
    
    
      public $productRules = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[product_nutrition.product_name]',
            'errors' => [
                'required' => 'Invalid Name.',
                'min_length' => 'Name is too short' ,
                "is_unique" =>'Name Not Available. Try Other.'
            ]
        ],
       
    ];

    
        public $serviceCat = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[p_service_category.name]',
            'errors' => [
                'required' => 'Invalid User Name.',
                'min_length' => 'Name is too short' ,
                "is_unique" =>'Name Not Available. Try Other.'
            ]
        ],
        'description'    => [
            'rules'  => 'required|min_length[10]',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
         'serviceId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Service Id.', 
                    ]
            ],
    ];
    
    
     public $userAddress = [
        'userId' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid UserId.',
               
            ]
        ],
        'area'    => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid Area'
            ]
        ],
         'location' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid location.', 
                    ]
            ],
         'city' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid City.', 
                    ]
            ],
            
         'state' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid State.', 
                    ]
            ],
             'pincode'    => [
            'rules'  => 'required|min_length[6]',
            'errors' => [
                'description' => 'Min. Lenght 6.'
            ]
        ],
         'address'    => [
            'rules'  => 'required',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
    ];
    
     public $rservice = [
        'serviceId' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid Name.'
            ]
        ],
        'serviceCatId'    => [
            'rules'  => 'required',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
         'rithvikId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid Date.', 
                    ]
            ],
    ];
    
    
     public $rserviceAll = [
        'serviceId' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid serviceId.'
            ]
        ],
         'rithvikId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid rithvikId.', 
                    ]
            ],
         'status' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'status field required.', 
                    ]
            ],
    ];
    
    
    public $serviceCatLocal = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[p_service_category_locale.name]',
            'errors' => [
                'required' => 'Invalid User Name.',
                'min_length' => 'Name is too short' 
            ]
        ],
        'description'    => [
            'rules'  => 'required|min_length[10]',
            'errors' => [
                'description' => 'Min. Lenght 10.'
            ]
        ],
         'serviceCatId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Service Id.', 
                    ]
            ],
            'locale' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Service Id.', 
                    ]
            ],
    ];
    
    
     public $login = [
        'username' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid User Name.',
            ]
        ],
        'password'    => [
            'rules'  => 'required',
            'errors' => [
                'password' => 'Please check the Password field. It does not appear to be valid.'
            ]
        ]
    ];
    
     public $mobile = [
        'username' => [
            'rules'  => 'required',
            'errors' => [
                'required' => 'Invalid Username.',
            ]
        ]
    ];
    
    
    

	//--------------------------------------------------------------------
	// Rules
	//--------------------------------------------------------------------
	
	 public $country = [
        'name' => [
            'rules'  => 'required|min_length[2]',
            'errors' => [
                
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
            ]
        ]
    ];
    
    
    public $state = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[state.name]',
            'errors' => [
                'is_unique' => 'Sorry. That Name has already been taken. Please choose another.',
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
                ]
            ],
            'countryId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Country Id.', 
                    ]
            ],
    ];
	
	 public $city = [
        'name' => [
            'rules'  => 'required|min_length[2]|is_unique[city.name]',
            'errors' => [
                'is_unique' => 'Sorry. That Name has already been taken. Please choose another.',
                'required' => 'Invalid  Name.',
                'min_length' => 'Name is too short' 
                ]
            ],
            'countryId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Entry.', 
                    ]
            ],
            'stateId' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Entry.', 
                    ]
            ],'latitude' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Entry.', 
                    ]
            ],'longitude' => [
                'rules'  => 'required',
                'errors' => [
                    'required' => 'Invalid  Entry.', 
                    ]
            ],
    ];
}
