<?php namespace App\Models;

use CodeIgniter\Model;


class ProductModel extends Model{
    
  protected $table = 'product_nutrition';
  
  protected $primaryKey = 'id';
  protected $allowedFields = [ 'product_name', 'cal_grm', 'cal_percent', 'fat_grm', 'fat_percent', 'carbs_grm', 'carbs_percent', 'protein_grm', 'protein_percent', 'summary','created_by','image_path','category_id','subcategory_id','description'];
  
  protected $useAutoIncrement = true;
  protected $useSoftDeletes = false;
   
  protected $useTimestamps = true;
  protected $createdField  = 'created_at';
  protected $updatedField  = 'updated_at';
  protected $deletedField  = 'deleted_at';
  


  public function getList($limit,$offset,$catId,$subCategoryId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition p');
    $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = p.id", 'left');
    
    $query ="p.*,IFNULL(pi.image_path,'') as productImage";
    
    
    if(!empty($catId)){
        $builder->where('p.category_id',$catId);  
    }
    
     if(!empty($subCategoryId)){
        $builder->where('p.subcategory_id',$subCategoryId);  
    }
  
    $builder->distinct();
   $builder->groupBy('p.id');
    $builder->select($query); 
    $builder->orderBy('p.id', 'ASC');
    if(!empty($limit) && (!empty($offset) || $offset == 0))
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

// public function getProductList(){ // BK need to add arguments.
      
     
//     $db = \Config\Database::connect();

//     $builder = $db->table('product_nutrition p');
//     $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = p.id", 'left');
    
//     $query ="p.*,pi.image_path as productImage";
    
    
//     // if(!empty($catId)){
//     //     $builder->where('p.category_id',$catId);  
//     // }
    
//     //  if(!empty($subCategoryId)){
//     //     $builder->where('p.subcategory_id',$subCategoryId);  
//     // }
  
//     $builder->distinct();
//   $builder->groupBy('p.id');
//     $builder->select($query); 
//     $builder->orderBy('p.id', 'ASC');
//     // if(!empty($limit) && (!empty($offset) || $offset == 0))
//     // $builder->limit($limit,$offset);

//     $query = $builder->get();
//     $result = array();
//     $data = array();
//     if($builder->countAll() > 0)
//     {
//       $result = $query->getResult();
//     }
//     return $result;
// }



public function getProductList($limit,$offset,$sectionId,$categoryId,$userId,$isOffer,$storeId,$tagIds){
      
     
    $db = \Config\Database::connect();

//     $builder = $db->table('product_nutrition p');

//     $query ="p.*, sc.name as sectionName";
// //   $builder->join('product_nutrition pn', "pn.product_id=p.id", 'left');
   
//   $builder->join('category sc', "sc.id=p.category_id", 'left');
   
   
   
//   if(!empty($storeId)){
//       $builder->join('store_product sp', "sp.product_id=p.id AND sp.store_id=$storeId", 'left');
//       $query =$query.",(CASE WHEN sp.product_availability IS NULL THEN 'YES' ELSE sp.product_availability END) as ProductStatus,(CASE WHEN sp.stock_availability IS NULL THEN 'YES' ELSE sp.stock_availability END) as StockStatus, sp.id as storeProductId";
      
//       $builder->where("(sp.product_availability='YES' OR sp.product_availability IS NULL)");
//   }
   
   
      $builder = $db->table('store_product sp');
     $builder->join('product_nutrition pn', "pn.id=sp.product_id", 'left');
      $builder->join('product_tag pt', "pt.product_id=sp.product_id", 'left');
       $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
      $query ="pn.*,sp.stock_availability,sp.product_availability,IFNULL(pi.image_path,'') as productImage";
 
    
     if(!empty($storeId)){
         $builder->where('sp.store_id',$storeId);  
    }
    
     if(!empty($sectionId)){
        $builder->where('sp.category_id',$sectionId);  
    }
    
    if(!empty($tagIds)){
        $tagIds = explode(",",$tagIds);
         $builder->whereIn('pt.tag_id',$tagIds);
    }
    
    // if(!empty($categoryId)){
    //     $builder->where('sp.category_id',$categoryId);  
    // }
    $builder->distinct();
     $builder->select($query); 
    $builder->orderBy('sp.id', 'ASC');
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    //echo $userId;
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    foreach($result as $item){
        $prices = $this->getPrices($item->id,$userId,$isOffer,$storeId);
        $data[]=array("item"=>$item,"prices"=>$prices);
        
    }
    }
    return $data;
}

 public function getPrices($productId,$userId,$isOffer,$storeId){
     
     
    $storePrices =  $this->getStorePrices($productId,$userId,$isOffer,$storeId);
   // $adminPrices =  $this->getAdminPrices($productId,$userId,$isOffer,$storeId);
    
    
    if(!empty($storePrices)){
        return $storePrices;
    }
    // else if(!empty($adminPrices)){
    //     return $adminPrices;
    // }
    else{
        return array();
    }
     
     
    /*$db = \Config\Database::connect();


    $sql ="select p.*,null as cartId from product_price p"; 
    
    if(!empty($userId)){
         
         $sql ="select p.*,uc.id as cartId,uc.quantity as cartQuantity,(CASE WHEN p.offer>0 THEN ((p.offer_price*uc.quantity)+(uc.quantity*(p.offer_price*p.c_gst/100))) ELSE ((p.price*uc.quantity)+(uc.quantity*(p.price*p.c_gst/100))) END) as itemTotal  from product_price p LEFT JOIN user_cart uc ON uc.price_id = p.id AND uc.user_id =$userId WHERE p.product_id =$productId";  
       
    }else{
        $sql = "select p.*,null as cartId,0 as cartQuantity,0 as itemTotal  from product_price p WHERE p.product_id =$productId";
    }
    
     if(strcmp($isOffer,"YES") ==0 ){
        $sql = $sql." AND p.offer>0"; 
     }
    
     if(!empty($storeId)){
        $sql = $sql." AND p.store_id=$storeId"; 
       
     }
    
    $query = $db->query($sql);
    $result = array();
     if($query->getResult() > 0)
    {
      $result = $query->getResult();
    
    }
  
    return $result;*/
 }
 
 public function getStorePrices($productId,$userId,$isOffer,$storeId){
     $db = \Config\Database::connect();


    $sql ="select p.*,null as cartId from product_price p"; 
    
    if(!empty($userId)){
         
         $sql ="select p.*,uc.id as cartId,uc.quantity as cartQuantity,(CASE WHEN p.offer>0 THEN ((p.offer_price*uc.quantity)+(uc.quantity*(p.offer_price*p.c_gst/100))) ELSE ((p.price*uc.quantity)+(uc.quantity*(p.price*p.c_gst/100))) END) as itemTotal  from product_price p LEFT JOIN user_cart uc ON uc.price_id = p.id AND uc.user_id =$userId WHERE p.status='YES' AND p.product_id =$productId";  
       
    }else{
        $sql = "select p.*,null as cartId,0 as cartQuantity,0 as itemTotal  from product_price p WHERE p.product_id =$productId";
    }
    
     if(strcmp($isOffer,"YES") ==0 ){
        $sql = $sql." AND p.offer>0  AND p.store_id=4"; 
     }
     
     
    
     if(!empty($storeId) && strcmp($isOffer,"YES") !=0 ){
        $sql = $sql." AND p.store_id='$storeId'"; 
       
     }
     
     
   //  echo $sql;
    
    $query = $db->query($sql);
    $result = array();
     if($query->getResult() > 0)
    {
      $result = $query->getResult();
    
    }
  
    return $result;
     
 }
 
 
  public function getAdminPrices($productId,$userId,$isOffer,$storeId){
     $db = \Config\Database::connect();


    $sql ="select p.*,null as cartId from product_price p"; 
    
    if(!empty($userId)){
         
         $sql ="select p.*,uc.id as cartId,uc.quantity as cartQuantity,(CASE WHEN p.offer>0 THEN ((p.offer_price*uc.quantity)+(uc.quantity*(p.offer_price*p.c_gst/100))) ELSE ((p.price*uc.quantity)+(uc.quantity*(p.price*p.c_gst/100))) END) as itemTotal  from product_price p LEFT JOIN user_cart uc ON uc.price_id = p.id AND uc.user_id =$userId WHERE p.product_id =$productId";  
       
    }else{
        $sql = "select p.*,null as cartId,0 as cartQuantity,0 as itemTotal  from product_price p WHERE p.product_id =$productId";
    }
    
     if(strcmp($isOffer,"YES") ==0 ){
        $sql = $sql." AND p.offer>0"; 
     }
    
    // if(!empty($storeId)){
        $sql = $sql." AND p.store_id=0"; 
       
    // }
    
    $query = $db->query($sql);
    $result = array();
     if($query->getResult() > 0)
    {
      $result = $query->getResult();
    
    }
  
    return $result;
     
 }
 

public function getProductInfo($productId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition p');

    $query ="p.*,pn.protein_grm";
   
     if(!empty($productId)){
        $builder->where('p.id',$productId);  
    }
    
    $builder->select($query); 
    
    $query = $builder->get();
    
    $result = array();


    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $data;
}

 public function getItemsCount($limit,$offset,$sectionId,$categoryId,$keyword){
     
    $total =  $this->getItemsCountValue($limit,$offset,$sectionId,$categoryId,"YES",$keyword);
    $pageCount =  $this->getItemsCountValue($limit,$offset,$sectionId,$categoryId,"",$keyword);
  
    
   if(!empty($total) && !empty($pageCount)){
        //return array("totalFilterCount"=>$total,"pageCount"=>round($total/$pageCount,0,PHP_ROUND_HALF_EVEN));
        return array("totalFilterCount"=>$total,"pageCount"=>ceil($total/$limit));  
    }else{
        
    return array("totalFilterCount"=>$total,"pageCount"=>ceil($limit));  
    }
 }


  public function getItemsCountValue($limit ="",$offset ="",$sectionId ="",$categoryId ="",$isTotal ="",$keyword=""){
      
  $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition p');

    if(!empty($isTotal)){
        $query ="count(p.id) as filterCount";
    }else{
        $query ="p.*";
    }
 
    
     if(!empty($sectionId)){
        $builder->where('p.category_id',$sectionId);  
    }
    
    if(!empty($categoryId)){
        $builder->where('p.subcategory_id',$categoryId);  
    }
    
    if(!empty($keyword)){
        $builder->like('p.product_name', $keyword,'both');
    }
        


    $builder->distinct();
    
      $builder->select($query);
    
    
    $builder->orderBy('p.id', 'ASC');
    
    if(!empty($limit) && (!empty($offset) || $offset==0)  && empty($isTotal))
    $builder->limit($limit,$offset);
    
    $query = $builder->get();
 
    $result = array();
    
    
     if($builder->countAll() > 0)
    {
      $result = $query->getResult();
      
    //  echo count($result);
    
   if(!empty($result)) {
          
          if($isTotal){    
              return $result[0]->filterCount;
          }else{
             return count($result);
          }
      }
    }
   
    return "0";
}


public function getCount($catId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition uc');
    
    $result=""; 
   
  if(!empty($catId)){
        $builder->where('uc.category_id',$catId);  
    }
      $result = $builder->countAllResults();
      if(!empty($result)){
          $result = strval($result);
      }
    
    
    return $result;
}

 public function storeProducts($sectionId,$storeId){
      
      $db = \Config\Database::connect();

    $builder = $db->table('product_nutrition cc');

    $builder->select("cc.*,IFNULL(c.id, 'NO') as storeProductId, IFNULL(c.status, 'NO') as storeProductStatus,IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    
    $builder->join('store_product c', "c.product_id=cc.id AND c.store_id='$storeId'",'left');
    $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = cc.id", 'left');
    $builder->join('product_price pp', "pp.product_id=c.product_id AND pp.store_id='$storeId'",'left');
     if(!empty($sectionId)){
         $builder->where('cc.subcategory_id',$sectionId); 
     }
     
    $builder->groupby("cc.id");
  $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;

  }
  
   public function storeEnabledProducts($sectionId,$storeId){
      
      $db = \Config\Database::connect();

    $builder = $db->table('store_product cc');

    $builder->select("c.*,IFNULL(cc.id, 'NO') as storeProductId, IFNULL(cc.status, 'NO') as storeProductStatus,IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    
    $builder->join('product_nutrition c', "c.id=cc.product_id",'left');
    $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = cc.product_id", 'left');
  $builder->join('product_price pp', "pp.product_id=cc.product_id",'left');
     if(!empty($sectionId)){
         $builder->where('c.subcategory_id',$sectionId); 
     }
     
      if(!empty($storeId)){
         $builder->where('cc.store_id',$storeId); 
     }
     
    $builder->groupby("cc.id");
  $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;

  }
  
  
  
   public function storeProductList($sectionId,$storeId){
      
      $db = \Config\Database::connect();

    $builder = $db->table('product_price pp');

    $builder->select("pp.*,c.product_name,sc.name as scName,pi.image_path");
    
    $builder->join('product_nutrition c', "c.id=pp.product_id",'left');
    $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = c.id", 'left');
    $builder->join('store_product cc', "cc.product_id=pp.product_id",'left');
    $builder->join('sub_category sc', "sc.id=c.subcategory_id",'left');
    
    
     if(!empty($sectionId)){
         $builder->where('c.subcategory_id',$sectionId); 
     }
     
      if(!empty($storeId)){
         $builder->where('pp.store_id',$storeId); 
     }
     
    $builder->groupBy("pp.id");
     $builder->orderBy("c.id");
  $query = $builder->get();
    $result = array();
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();

    }
    return $result;

  }
  
    public function getSearchStoreList($keyword,$latitude,$longitude){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_product p');
      $builder->join('store s', "s.id=p.store_id", 'left');
      $builder->join('product_nutrition pn', "pn.id=p.product_id", 'left');
       $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
       
    $query ="p.id as productId, pn.product_name as productName, IFNULL(pi.image_path,'') as productImage, s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance";
    
    
     $builder->where("s.status","YES");
    
    $builder->having('s.radius >= distance');
   
   $builder->orderBy('distance', 'ASC');
   
    $builder->like('pn.product_name', $keyword,'both');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('p.id');
    
  
    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    //echo $userId;
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    // foreach($result as $item){
    //     $prices = $this->getPrices($item->productId,"","NO",$item->id);
    //     $data[]=array("item"=>$item,"prices"=>$prices);
        
    // }
    }
    return $result;
}

public function adminSearchList($limit,$offset,$keyword,$userId,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_product sp');
     $builder->join('product_nutrition pn', "pn.id=sp.product_id", 'left');
       $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
      $query ="pn.*,sp.stock_availability,IFNULL(pi.image_path,'') as productImage";
 
    
     if(!empty($storeId)){
         $builder->where('sp.store_id',$storeId);  
    }
    
 
    $builder->like('pn.product_name', $keyword,'left');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('sp.id');
    
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    }
    return $result;
}

public function getSearchList($limit,$offset,$keyword,$userId,$storeId){
      
     
    $db = \Config\Database::connect();

    $builder = $db->table('store_product sp');
     $builder->join('product_nutrition pn', "pn.id=sp.product_id", 'left');
       $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
      $query ="pn.*,sp.stock_availability,IFNULL(pi.image_path,'') as productImage";
 
    
     if(!empty($storeId)){
         $builder->where('sp.store_id',$storeId);  
    }
    
 
    $builder->like('pn.product_name', $keyword,'both');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('sp.id');
    
    if(!empty($limit) && (!empty($offset) || $offset==0))
    $builder->limit($limit,$offset);

    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    //echo $userId;
    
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

public function productStoresByTags($limit,$offset,$userId,$storeId,$tagId,$latitude,$longitude){
      
     
     $db = \Config\Database::connect();

    $builder = $db->table('store_product p');
      $builder->join('store s', "s.id=p.store_id", 'left');
      $builder->join('product_nutrition pn', "pn.id=p.product_id", 'left');
       $builder->join('product_image pi', "pi.id = (select max(id) from product_image p2 where p2.product_id=pi.product_id) AND pi.product_id = pn.id", 'left');
       $builder->join('product_tag pt', "pt.product_id=p.product_id", 'left');
       
    $query ="p.id as productId, pn.product_name as productName, IFNULL(pi.image_path,'') as productImage, s.*,ROUND((6371 * 2 * ASIN(SQRT( POWER(SIN(($latitude -abs(s.latitude))*pi()/180/2),2)+COS($latitude*pi()/180 )*COS(abs(s.latitude)*pi()/180) *POWER(SIN(($longitude-s.longitude)*pi()/180/2), 2)))),2) as distance";
    
    
      $builder->where("s.status","YES");
    
     $builder->having('s.radius >= distance');
   
   $builder->orderBy('distance', 'ASC');
   
    if(!empty($tagId)){
         $builder->where('pt.tag_id',$tagId);
    }else{
        return array();
    }
    
   
 //   $builder->like('pn.product_name', $keyword,'both');
    $builder->distinct();
    $builder->select($query); 
     
     $builder->groupBy('p.id');
    
  
    $query = $builder->get();
    
    $result = array();
    $data = array();
    
    //echo $userId;
    
    if($builder->countAll() > 0)
    {
      $result = $query->getResult();
    
    // foreach($result as $item){
    //     $prices = $this->getPrices($item->productId,"","NO",$item->id);
    //     $data[]=array("item"=>$item,"prices"=>$prices);
        
    // }
    }
    return $result;
}

}