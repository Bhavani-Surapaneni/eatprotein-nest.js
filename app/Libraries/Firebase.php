<?php

use Kreait\Firebase\Factory;

class Firebase {

    protected $messaging;

    public function __construct()

    
    {
        $serviceAccountPath =  APPPATH.'Config/serviceKey.json';
        

        // Initialize Firebase
        $factory = (new Factory)
            ->withServiceAccount($serviceAccountPath);

        $this->messaging = $factory->createMessaging();
    }

    public function getMessaging()
    {
        return $this->messaging;
    }
}