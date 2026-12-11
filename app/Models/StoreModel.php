<?php namespace App\Models;

use CodeIgniter\Model;


class StoreModel extends Model{
    
  protected $table = 'store';

  protected $primaryKey = 'id';
  protected $allowedFields = ['free_delivery_min','store_category_id','store_id','section_id','category_id','image_path','name','city','address','latitude', 'longitude',
    'landmark','radius','delivery_charge','carry_bag','contact_name', 'contact_one', 'contact_two','status','views_count','avg_rating','wishlist_count','min_price','max_price','time_slot','is_veg','max_offer','delivery_time','fssai','gst','location_name','created_by','delivery_time','serving_status','max_offer_product_id','franchise_id','store_type','open_time','close_time'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = true;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$status,$frId,$catId,$cityName,$areaName){
      
     
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');
    
    $builder->join('category c', "c.id =cc.section_id", 'left');
       $builder->join('user u', 'u.id = cc.franchise_id', 'left');

    $builder->select('cc.*,c.name as categoryName,u.name as frName'); 
    
    if(!empty($frId)){
       $builder->where("cc.franchise_id", $frId); 
    }
    
    if(!empty($catId)){
       $builder->where("cc.section_id", $catId); 
    }
   if(!empty($cityName)){
       $builder->where("cc.city", $cityName); 
    }
    
    if(!empty($areaName)){
       $builder->where("cc.location_name", $areaName); 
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


//  public function getCityList(){
      
     
//     $db = \Config\Database::connect();

//     $builder = $db->table('store cc');

//     $builder->distinct();
//     $builder->select('cc.location_name as city'); 
    
    
//     if(!empty($limit) && !empty($offset))
//     $builder->limit($limit,$offset);

//     $query = $builder->get();
//     $result = array();
//     $data = array();
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getResult();

//     }
//     return $result;
// }

// Goutham Changes
public function getCityList()
{
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');
    $builder->distinct();
    $builder->select('cc.location_name AS city');
    $builder->where('cc.status', 'YES');

    return $builder->get()->getResult();
}

 public function getStoreLocations($foId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');

    $builder->distinct();
    $builder->select('cc.location_name,cc.city,cc.latitude,cc.longitude'); 
    if(!empty($foId)){
       $builder->where("cc.franchise_id", $foId); 
    }
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
     $builder->groupBy('cc.location_name');
      $builder->orderBy('cc.city', 'ASC');
      $builder->where('cc.status', 'YES');

    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;
}


 public function getAvalableLocations(){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store cc');

    $builder->distinct();
    $builder->select('cc.city'); 
    
    
    if(!empty($limit) && !empty($offset))
    $builder->limit($limit,$offset);
    
     $builder->groupBy('cc.city');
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

 public function getNearbyStores($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId,$tags,$foId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');
    $builder->join('user u', 'u.id = s.franchise_id', 'left');
    

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,'' as productName, '' as offerMax,'' as productImage,c.name as categoryName,u.name as frName"; 
     
     $builder->join('category c', "c.id =s.section_id", 'left');
     $builder->join('store_tag st', "st.store_id=s.id", 'left');

   if(!empty($tags)){
        $tagIds = explode(",",$tags);
         $builder->whereIn('st.tag_id',$tagIds);
  }
  
  if(!empty($foId)){
      $builder->where("s.franchise_id",$foId);
  }
     
    $builder->where("s.status","YES");
    
     $builder->having('s.radius >= distance');
     $builder->orderBy('serving_status', 'ASC');
   
   $builder->orderBy('distance', 'ASC');
   $builder->orderBy('avg_rating', 'DESC');
   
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
    //$builder->groupBy("s.id");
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
     
    // $builder->groupBy('s.id');
     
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
      
     
   /* $db = \Config\Database::connect();

    $builder = $db->table('store s');

      $query ="s.*, ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance, pn.product_name as productName, MAX(pp.offer) as offerMax"; 
    // log_message('error',$query);
    // echo $query;
    $builder->join('product_price pp', "pp.store_id=s.id", 'left');
     $builder->join('product_nutrition pn', "pn.id=pp.product_id", 'left');
      $builder->join('store_category sc', "sc.category_id=pn.category_id", 'left');
      $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
  
    
    $builder->where("s.status","YES");
     $builder->where("sc.status","YES");
     $builder->where("s.serving_status","YES");
     $builder->having('s.max_offer > 0');
     $builder->having('s.radius >= distance');
    $builder->orderBy('s.max_offer', 'DESC');
   
   //$builder->groupBy('s.id');
     $builder->select($query); 
   //$builder->limit($limit,$offset);
   $builder->limit(5,0);
    
    $query = $builder->get();
    $result = array();
    //	log_message('error', "$latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId");
    //		log_message('error',$db->getLastQuery());
     
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
     
    }
    //return $result;*/
    return [];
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
//New functions using limit and offset
public function newGetList($limit,$offset,$status,$frId,$catId,$cityName,$areaName){
      
     
     
  $db = \Config\Database::connect();

  $builder = $db->table('store cc');
  
  $builder->join('category c', "c.id =cc.section_id", 'left');
     $builder->join('user u', 'u.id = cc.franchise_id', 'left');

  $builder->select('cc.*,c.name as categoryName,u.name as frName'); 
  
  if(!empty($frId)){
     $builder->where("cc.franchise_id", $frId); 
  }
  
  if(!empty($catId)){
     $builder->where("cc.section_id", $catId); 
  }
 if(!empty($cityName)){
     $builder->where("cc.city", $cityName); 
  }
  
  if(!empty($areaName)){
     $builder->where("cc.location_name", $areaName); 
  }
  
  if (!empty($limit) && (!is_null($offset))) {
    $builder->limit($limit, $offset);
  }
  $totalCount =  $builder->countAllResults(FALSE);

  $query = $builder->get();
  $result = array();
  if ($totalCount > 0) {
    $result = $query->getResult();
    
  }
  return ['total' => $totalCount, 'result' => $result];
}

public function getNewAdminSearchStores($keyword,$limit =0 ,$offset =0){
      
     
  $db = \Config\Database::connect();

  $builder = $db->table('store s');

   $query ="s.*";
   
  
   $builder->like('s.name', $keyword,'both');
  $builder->distinct();
  $builder->select($query); 
   
   $builder->groupBy('s.id');
   
   if (!empty($limit) && (!is_null($offset))) {
    $builder->limit($limit, $offset);
  }
  $totalCount =  $builder->countAllResults(FALSE);
  
  $query = $builder->get();
  $result = array();
  
  if ($totalCount > 0) {
    $result = $query->getResult();
    
  }
  return ['total' => $totalCount, 'result' => $result];
}

public function getNewNearbyStores($latitude,$longitude,$limit,$offset,$userId,$categoryId,$sectionId,$tags,$foId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store s');
    $builder->join('user u', 'u.id = s.franchise_id', 'left');
    

     $query ="s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance,'' as productName, '' as offerMax,'' as productImage,c.name as categoryName,u.name as frName"; 
     
     $builder->join('category c', "c.id =s.section_id", 'left');
     $builder->join('store_tag st', "st.store_id=s.id", 'left');

   if(!empty($tags)){
        $tagIds = explode(",",$tags);
         $builder->whereIn('st.tag_id',$tagIds);
  }
  
  if(!empty($foId)){
      $builder->where("s.franchise_id",$foId);
  }
     
    $builder->where("s.status","YES");
    
    //$builder->where("s.radius >","distance");
      $builder->groupBy('s.id');

 $builder->having('s.radius >= distance');

   
   
   $builder->orderBy('serving_status', 'ASC');
  $builder->orderBy('distance', 'ASC');
  $builder->orderBy('avg_rating', 'DESC');
   
     if(empty($categoryId) && !empty($sectionId)){
        
         $builder->where("s.section_id",$sectionId);
    }
    
   
     $builder->select($query); 
   
     
     $totalCount= $builder->countAllResults(FALSE);
  
 
 
   if (!empty($limit) && (!is_null($offset))) {
    $builder->limit($limit, $offset);
  }
   
    $query = $builder->get();
 
  $result = array();
  
  //if ($totalCount > 0) {
    $result = $query->getResult();
    
   
   // echo $db->getLastQuery();
//  }
  return ['total' => $totalCount, 'result' => $result];

}

//To get data for settlements page on CMS
public function getStoreSettlements($date){
    
  $db = \Config\Database::connect();

  $builder = $db->table('store_order so');
  $builder->distinct('so.id as order_id');
   $builder->select("count(so.id) as order_count,so.store_id as store_id,s.name as store_name,s.location_name as store_location,format(SUM(so.tax),2) as total_tax,SUM(so.total_price) as total_order,so.dated as order_date,op.pay_mode");
  $builder->join('store  s', "so.store_id= s.id", 'inner');
  $builder->join('order_payment op', "so.id= op.order_id", 'inner');
  
  if(!empty($date)){
   $builder->where("so.dated",$date);
  }
  
  $builder->groupBy('so.store_id,op.pay_mode');
  
  
  $query = $builder->get();
  $result = array();
  
  
    $result = $query->getResult();
   
  
  return $result;
}

public function getStoresByMarketingExe($limit,$offset,$exeid){
      
     
     
  $db = \Config\Database::connect();

  $builder = $db->table('store cc');
  
  
     $builder->join('user u', 'u.id = cc.created_by', 'inner');
     $builder->join('category c', "c.id =cc.section_id", 'inner');

  $builder->select('cc.*,c.name as categoryName,u.name as executive_name'); 
  
  if(!empty($exeid)){
     $builder->where("cc.created_by", $exeid); 
  }
  
 
  
  
  
  if (!empty($limit) && (!is_null($offset))) {
    $builder->limit($limit, $offset);
  }
  $totalCount =  $builder->countAllResults(FALSE);

  $query = $builder->get();
  $result = array();
  if ($totalCount > 0) {
    $result = $query->getResult();
    
  }
  return ['total' => $totalCount, 'result' => $result];
}

public function getStoreAmount($storeId,$date=''){
     $db = \Config\Database::connect();

    $builder = $db->table('payment_fo fo');
  
    $builder->select("ROUND(SUM(fo.store_payment)) as total_store_amount"); 
     if(!empty($storeId)){
        $builder->where('fo.store_id',$storeId);  
    }
     if(!empty($date)){
        $builder->where('fo.dated',$date);  
    }
   
     $builder->where('fo.status','ORDER_PROCESSED');  
    
    $query = $builder->get();
    $result = array();
    $data = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getRow();
    }
    return $result->total_store_amount;
    
}  



}