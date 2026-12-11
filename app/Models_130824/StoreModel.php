<?php namespace App\Models;

use CodeIgniter\Model;


class StoreModel extends Model{
    
  protected $table = 'store';

  protected $primaryKey = 'id';
  protected $allowedFields = ['store_category_id','store_id','section_id','category_id','image_path','name','city','address','latitude', 'longitude',
    'landmark','radius','delivery_charge','carry_bag','contact_name', 'contact_one', 'contact_two','status','views_count','avg_rating','wishlist_count','min_price','max_price','time_slot','is_veg','max_offer','delivery_time','fssai','gst','location_name','created_by','delivery_time','serving_status','max_offer_product_id','franchise_id'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$status,$frId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');
    
    $builder->join('category c', "c.id =cc.section_id", 'left');

    $builder->select('cc.*,c.name as categoryName'); 
    
    if(!empty($frId)){
       $builder->where("cc.franchise_id", $frId); 
    }
   
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}


 public function getCityList(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');

    $builder->distinct();
    $builder->select('cc.location_name as city'); 
    
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}

 public function getStoreLocations(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');

    $builder->distinct();
    $builder->select('cc.location_name, cc.city'); 
    
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
     $builder->groupBy('cc.location_name');
      $builder->orderBy('cc.city', 'ASC');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}

 public function getNearbyStore($latitude,$longitude){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

    $builder->select("s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) distance,'' as productName, '' as offerMax,'' as productImage"); 
   
    
    $builder->where("status","YES");
    
    $builder->having('s.radius >= distance');
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if(!empty($result))
      return $result[0];    
    }
    return null;
}

 public function getNearbyStores($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId,$tags){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,'' as productName, '' as offerMax,'' as productImage"; 
     
     $builder->join('store_tag st', "st.store_id=s.id", 'left');

   if(!empty($tags)){
        $tagIds = explode(",",$tags);
         $builder->whereIn('st.tag_id',$tagIds);
  }
     
    $builder->where("s.status","YES");
    
     $builder->having('s.radius >= distance');
   
   $builder->orderBy('distance', 'ASC');
   
     if(empty($categoryId) && !empty($sectionId)){
        
         $builder->where("s.section_id",$sectionId);
    }
    
    // if(!empty($categoryId)){
        
    //     $storeIds = $this->getStoreIds($categoryId);
    //   // print_r($storeIds);
    //     if(!empty($storeIds)){
    //      $builder->whereIn('s.id',$storeIds);
    //   }else{
    //      // $builder->where("s.section_id",$sectionId);
    //       $builder->where('s.id',"0");
    //   }
    //     // $builder->where("s.category_id",$categoryId);
    // }
    
     $builder->select($query); 
     
     if(!empty($limit) && ($offset==0 || !empty($offset)))
    $builder->limit($limit,$offset);
    $builder->groupBy("s.id");
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}



 public function storesByEmployee($empId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*";
     
     if(!empty($empId)){
        
         $builder->where("s.created_by",$empId);
    }

    $builder->select($query); 
     
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}

 public function servingStatus($storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*";
     
     if(!empty($storeId)){
        
         $builder->where("s.id",$storeId);
    }

    $builder->select($query); 
     
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      if(!empty($result)){
          return array("status"=>$result[0]->serving_status);
      }else{
         return array("status"=>"NO"); 
      }
     
    }
    return $result;
}


public function getStoreIds($categoryId){
      
    
    $db = \Config\Database::connect();

    $builder = $db->table('section_store_id');
        
    $builder->select('store_id'); 
    
    if(!empty($categoryId)){
        $builder->where('store_category_id',$categoryId);  
    }
  
   $builder->where('status',"YES");  
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return array_column($result,"store_id");
    }
   
    
    return $result;
}


public function getSearchStores($latitude,$longitude,$limit,$offset,$userId,$keyword){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,'' as productName, '' as offerMax,'' as productImage"; 
    
     
   
    
    // if(!empty($userId)){
    //      $query =$query.", w.id as wishListId";
    //      $builder->join('store_wishlist w', "w.store_id = s.id AND w.user_id =$userId", 'left');
    // }
    
    $builder->where("s.status","YES");
    
    $builder->having('s.radius >= distance');
   
   $builder->orderBy('distance', 'ASC');
   
     
    
     $builder->like('s.name', $keyword,'both');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('s.id');
     
     if(!empty($limit) && ($offset==0 || !empty($offset)))
    $builder->limit($limit,$offset);
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}


public function getAdminSearchStores($keyword){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*";
     
    
     $builder->like('s.name', $keyword,'both');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('s.id');
     
     if(!empty($limit) && ($offset==0 || !empty($offset)))
    $builder->limit($limit,$offset);
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}

public function timeSlots(){
    
    $ReturnArray = array();
    
    $Duration = 60;
    $Deley = 60;
    
    
    // Morning
    
    $StartTime    = strtotime ("2018-05-12 07:00"); //Get Timestamp
    $EndTime      = strtotime ("2018-05-12 12:00"); //Get Timestamp

    $AddMins  = (($Duration * 60)+($Deley * 60));

   
   while ($StartTime <= $EndTime) //Run loop
    {
        $ReturnArray[] = array("startTime"=>date ("g:i A", $StartTime),"endTime"=>date('g:i A',strtotime('+'.$Duration.' minutes',$StartTime)));
       // $ReturnArray[] = date ("G:i A", $StartTime);
        $StartTime += $AddMins; //Endtime check
    }
    
    
      // Evening
    
    $StartTime    = strtotime ("2018-05-12 15:30"); //Get Timestamp
    $EndTime      = strtotime ("2018-05-12 20:00"); //Get Timestamp

    $AddMins  = (($Duration * 60)+($Deley * 60));

   
    while ($StartTime <= $EndTime) //Run loop
    {
        $ReturnArray[] = array("startTime"=>date ("g:i A", $StartTime),"endTime"=>date('g:i A',strtotime('+'.$Duration.' minutes',$StartTime)));
       // $ReturnArray[] = date ("G:i A", $StartTime);
        $StartTime += $AddMins; //Endtime check
    }
    
    return $ReturnArray;
}



/*
public function getWishList($userId,$limit,$offset){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

    $query ="s.*";
    
    
    if(!empty($userId)){
         $query =$query.", w.id as wishListId";
         $builder->join('store_like w', "w.store_id = s.id AND w.user_id =$userId", 'left');
    }
    $wishlistIds = $this->getWishListIds($userId);
    if(!empty($wishlistIds)){
         $builder->whereIn('s.id',$wishlistIds);
    }else{
        return array();
    }
    $builder->groupBy('s.id');
    $builder->distinct();
     $builder->select($query); 
    
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
      foreach($result as $item){
        $prices = $this->getPrices($item->id,$userId,"NO",$storeId);
        $data[]=array("item"=>$item,"prices"=>$prices);
    }
    }
    return $data;
}

public function getWishListIds($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_like uc');
        
    $builder->select('uc.store_id'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
  
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return array_column($result,"store_id");
    }
   
    
    return $result;
}*/



  
  public function getWishList($limit,$offset,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store p');

    $query ="p.*";
    
    if(!empty($userId)){
         $query =$query.", w.id as wishListId";
         $builder->join('store_wishlist w', "w.store_id = p.id AND w.user_id =$userId", 'left');
    }
    $wishlistIds = $this->getWishListIds($userId);
    if(!empty($wishlistIds)){
         $builder->whereIn('p.id',$wishlistIds);
    }else{
        return array();
    }
   // $builder->groupBy('p.id');
    $builder->distinct();
     $builder->select($query); 
    
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
  
    }
    return $result;
}

public function getWishListIds($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_wishlist uc');
        
    $builder->select('uc.store_id'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
  
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return array_column($result,"store_id");
    }
   
    
    return $result;
}


public function getRecentList($limit,$offset,$userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store p');

    $query ="p.*, '' as distance";
    
   
    // if(!empty($userId)){
    //      $query =$query.", w.id as wishListId";
    //      $builder->join('store_wishlist w', "w.store_id = p.id AND w.user_id =$userId", 'left');
    // }
    // $wishlistIds = $this->getRecentListIds($userId);
    // if(!empty($wishlistIds)){
    //      $builder->whereIn('p.id',$wishlistIds);
    // }else{
    //     return array();
    // }
    //$builder->groupBy('p.id');
    
    
    $builder->distinct();
     $builder->select($query); 
    
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}

public function getRecentListIds($userId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('user_recent_view uc');
        
    $builder->select('uc.store_id'); 
    
    if(!empty($userId)){
        $builder->where('uc.user_id',$userId);  
    }
  $builder->orderBy('uc.id', 'DESC');
   
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      return array_column($result,"store_id");
    }
   
    
    return $result;
}


public function getNearbyTopRated($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,'' as productName, '' as offerMax,'' as productImage"; 
   
     
   
    
    // if(!empty($userId)){
    //      $query =$query.", w.id as wishListId";
    //      $builder->join('store_wishlist w', "w.store_id = s.id AND w.user_id =$userId", 'left');
    // }
    
    $builder->where("s.status","YES");
    
    $builder->having('s.radius >= distance');
     $builder->where('s.max_offer > 0');
    $builder->where("s.serving_status","YES");
   //$builder->orderBy('distance', 'ASC');
   $builder->orderBy('s.avg_rating', 'DESC');
   
   
    /* if(empty($categoryId) && !empty($sectionId)){
        
         $builder->where("s.section_id",$sectionId);
    }
    
    if(!empty($categoryId)){
        
         $builder->where("s.category_id",$categoryId);
    }*/
    
     $builder->select($query); 
     
     //if(!empty($limit) && ($offset==0 || !empty($offset)))
   // $builder->limit($limit,$offset);
   $builder->limit(15,0);
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}


public function getNearbyTopOffer($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,pn.product_name as productName, MAX(pp.offer) as offerMax,pi.image_path as productImage"; 
    $builder->join('product_price pp', "pp.store_id=s.id", 'left');
     $builder->join('product_nutrition pn', "pn.id=pp.product_id", 'left');
      $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
  
    
    $builder->where("s.status","YES");
     $builder->where("s.serving_status","YES");
     $builder->having('s.max_offer > 0');
     $builder->having('s.radius >= distance');
    $builder->orderBy('s.max_offer', 'DESC');
   
   $builder->groupBy('s.id');
     $builder->select($query); 
   $builder->limit(15,0);
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}
public function spTags($storeId){
    
    $db = \Config\Database::connect();

    $builder = $db->table('store_product sp');

     $query ="t.id,t.name";
    $builder->join('product_tag pt', "pt.product_id= sp.product_id", 'left');
    $builder->join('tag t', "t.id= pt.tag_id", 'left');
    
    if(!empty($storeId)){
     $builder->where("sp.store_id",$storeId);
    }
    $builder->where('t.name IS NOT NULL');
    $builder->groupBy('t.name');
   
   
     $builder->select($query); 
   $builder->limit(15,0);
    
    $query = $builder->get();
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    return $result;
}
}