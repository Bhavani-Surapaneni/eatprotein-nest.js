<?php namespace App\Models;

use CodeIgniter\Model;


class BannerModel extends Model{
    
  protected $table = 'banner';
  
  protected $primaryKey = 'id';
  protected $allowedFields = ['name', 'description', 'web_url', 'image_path', 'type', 'status', 'latitude', 'longitude', 'option_key', 'option_value','radius'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getBannerList($limit,$offset,$status,$type,$option,$latitude,$longitude){
      
    $db = \Config\Database::connect();

    $builder = $db->table('banner b');


    $query = "b.*";
    
     if(!empty($status)){
         $builder->where('b.status',$status);  
     }
     
      if(!empty($option)){
         $builder->where('b.option_key',$option); 
       
     }
    
      if(!empty($type)){
         $builder->where('b.type',$type);
         
            if((strcmp($type,"HOME") ==0)){
            $builder->join('tag t', "t.id=b.option_value", 'left');
            $query = $query.",t.name as tagName";
         }else if((strcmp($type,"CATEGORY") ==0)){
            $builder->join('store s', "s.id=b.option_value", 'left');
            $query = $query.",s.id as storeId,s.delivery_time,s.name as storeName,s.image_path as storeImagePath";
         }
     }
    
     $builder->select($query); 
    if(!empty($limit) &&  (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);


    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
     
      $result = $query->getResult();
    }
    
    return $result;
}


 public function getAppBannerList($limit,$offset,$status,$type,$option,$latitude,$longitude){
      
    $db = \Config\Database::connect();

    $builder = $db->table('banner b');


    $query = "b.*";
    
    
    $builder->where('b.status',"ACTIVE");  


     
      if(!empty($option)){
         $builder->where('b.option_key',$option);  
     }
    
      if(!empty($type)){
         $builder->where('b.type',$type);  
         
         if((strcmp($type,"HOME") ==0)){
            $builder->join('tag t', "t.id=b.option_value", 'left');
            $query = $query.",t.name as tagName";
         }else if((strcmp($type,"CATEGORY") ==0)){
            $builder->join('store s', "s.id=b.option_value", 'left');
            $query = $query.",s.id as storeId,s.delivery_time,s.name as storeName,s.image_path as storeImagePath,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(b.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(b.latitude)*pi()/180) *POWER(SIN(($longitude-b.longitude)*pi()/180/2), 2)))),2) as distance";
           $builder->having('b.radius >= distance');

         }
     }
    
     $builder->select($query); 
    if(!empty($limit) &&  (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);


    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
     if((strcmp($type,"CATEGORY") ==0)){
        $result = $query->getResult();
        return $result; 
     }else if((strcmp($type,"HOME") ==0)){
        $result = $query->getResult();
        $locationList = $this->getLocationBannerList($latitude,$longitude);

        $data = array();
        
        if(!empty($result)){
            foreach($result as $item){
               $data[]=$item;
             }    
        }
        
         if(!empty($locationList)){
            foreach($locationList as $item){
               $data[]=$item;
             }    
        }


        return $data; 
     }
    }
    
    return $result;
}


  public function getLocationBannerList($latitude,$longitude){
      
    $db = \Config\Database::connect();

    $builder = $db->table('banner b');


    $query = "b.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(b.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(b.latitude)*pi()/180) *POWER(SIN(($longitude-b.longitude)*pi()/180/2), 2)))),2) as distance";
     $builder->having('b.radius >= distance');
    
     $builder->where('b.status',"ACTIVE");
     $builder->where('b.type',"LOCATION");  
    $builder->select($query); 
    $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
     
      $result = $query->getResult();
    }
    
    return $result;
}

  
}