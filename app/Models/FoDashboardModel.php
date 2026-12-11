<?php namespace App\Models;

use CodeIgniter\Model;


class FoDashboardModel extends Model{
    

public function getOrdersCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_order uo');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getEmployeesCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user uo');
    $builder->whereIn("uo.role_id",array("3","6","7"));
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}

public function getCustomerCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user uo');
    $builder->where("uo.role_id","5");
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getLocationsCount(){
      
     
   $db = \Config\Database::connect();

    $builder = $db->table('store cc');

    $builder->distinct();
    $builder->groupBy('cc.location_name');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getStoresCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store uo');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


public function getProductsCount(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition uo');
    
    $result=""; 
   
    $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    return $result;
}


  
}