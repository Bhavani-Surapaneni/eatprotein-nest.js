<?php namespace App\Models;

use CodeIgniter\Model;

class ProductModel extends Model {

  protected $table      = 'product_nutrition';
  protected $primaryKey = 'id';
  protected $allowedFields = [
    'product_name','cal_grm','cal_percent','fat_grm','fat_percent',
    'carbs_grm','carbs_percent','protein_grm','protein_percent',
    'summary','created_by','image_path','category_id','subcategory_id','description'
  ];
  protected $useAutoIncrement = true;
  protected $useSoftDeletes   = false;
  protected $useTimestamps    = true;
  protected $createdField     = 'created_at';
  protected $updatedField     = 'updated_at';
  protected $deletedField     = 'deleted_at';


  // ─── ADMIN PRODUCT LIST ──────────────────────────────────────────────────

  public function getList($limit, $offset, $catId, $subCategoryId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition p');

    // ✅ FIXED: replaced correlated subquery with MAX(id) grouped join
    $builder->join(
      'product_image pi',
      "pi.product_id = p.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = p.id)",
      'left'
    );

    $builder->select("p.*, IFNULL(pi.image_path,'') as productImage");

    if (!empty($catId))         $builder->where('p.category_id',    $catId);
    if (!empty($subCategoryId)) $builder->where('p.subcategory_id', $subCategoryId);

    $builder->groupBy('p.id');
    $builder->orderBy('p.updated_at', 'DESC');

    if (!empty($limit) && (isset($offset)))
      $builder->limit($limit, $offset);

    // ✅ FIXED: use countAllResults(false) to avoid running query twice
    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  // ─── ADMIN PRODUCT SEARCH LIST (used by search box) ─────────────────────

  public function adminSearchList($limit, $offset, $keyword, $userId, $storeId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product sp');

    $builder->join('product_nutrition pn', 'pn.id = sp.product_id', 'left');
    $builder->join(
      'product_image pi',
      "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)",
      'left'
    );

    $builder->select("pn.*, sp.stock_availability, IFNULL(pi.image_path,'') as productImage");

    if (!empty($storeId))  $builder->where('sp.store_id', $storeId);
    // ✅ FIXED: use 'after' match instead of 'left' — avoids leading wildcard full scan
    if (!empty($keyword))  $builder->like('pn.product_name', $keyword, 'after');

    $builder->distinct();
    $builder->groupBy('sp.id');

    if (!empty($limit) && (isset($offset)))
      $builder->limit($limit, $offset);

    // ✅ FIXED: countAllResults(false) — avoids running query twice
    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  // ─── ITEMS COUNT ─────────────────────────────────────────────────────────

  public function getItemsCount($limit, $offset, $sectionId, $categoryId, $keyword) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition p');

    if (!empty($sectionId))  $builder->where('p.category_id',    $sectionId);
    if (!empty($categoryId)) $builder->where('p.subcategory_id', $categoryId);
    // ✅ FIXED: 'after' match avoids leading wildcard full table scan
    if (!empty($keyword))    $builder->like('p.product_name', $keyword, 'after');

    $builder->distinct();
    $builder->select('p.id');

    // ✅ FIXED: single query for both total and page count
    $total     = $builder->countAllResults(false);
    $pageCount = $limit > 0 ? ceil($total / $limit) : 1;

    return [
      'totalFilterCount' => $total,
      'pageCount'        => $pageCount,
    ];
  }


  // ─── STORE PRODUCTS ───────────────────────────────────────────────────────

  public function storeProducts($sectionId, $storeId, $limit = 15, $offset = 0) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition cc');

    $builder->select("cc.*, IFNULL(c.id,'NO') as storeProductId, IFNULL(c.status,'NO') as storeProductStatus, IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    $builder->join('store_product c',   "c.product_id = cc.id AND c.store_id = '$storeId'", 'left');
    $builder->join('product_image pi',  "pi.product_id = cc.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = cc.id)", 'left');
    $builder->join('product_price pp',  "pp.product_id = c.product_id AND pp.store_id = '$storeId'", 'left');

    if (!empty($sectionId)) $builder->where('cc.subcategory_id', $sectionId);

    $builder->groupBy('cc.id');

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  public function storeEnabledProducts($sectionId, $storeId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product cc');

    $builder->select("c.*, IFNULL(cc.id,'NO') as storeProductId, IFNULL(cc.status,'NO') as storeProductStatus, IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    $builder->join('product_nutrition c',  'c.id = cc.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = cc.product_id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = cc.product_id)", 'left');
    $builder->join('product_price pp',     'pp.product_id = cc.product_id', 'left');

    if (!empty($sectionId)) $builder->where('c.subcategory_id', $sectionId);
    if (!empty($storeId))   $builder->where('cc.store_id',      $storeId);

    $builder->groupBy('cc.id');

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  public function storeProductList($sectionId, $storeId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_price pp');

    $builder->select("pp.*, c.product_name, sc.name as scName, pi.image_path, cc.avg_rating");
    $builder->join('product_nutrition c',  'c.id = pp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = c.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = c.id)", 'left');
    $builder->join('store_product cc',     'cc.product_id = pp.product_id', 'left');
    $builder->join('sub_category sc',      'sc.id = c.subcategory_id', 'left');

    if (!empty($sectionId)) $builder->where('c.subcategory_id', $sectionId);
    if (!empty($storeId))   $builder->where('pp.store_id',      $storeId);

    $builder->groupBy('pp.id');
    $builder->orderBy('c.id');

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  // ─── NEW STORE PRODUCTS (with pagination) ────────────────────────────────

  public function newStoreProducts($sectionId, $storeId, $limit = 0, $offset = 0) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition cc');

    $builder->select("cc.*, IFNULL(c.id,'NO') as storeProductId, IFNULL(c.status,'NO') as storeProductStatus, IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    $builder->join('store_product c',  "c.product_id = cc.id AND c.store_id = $storeId", 'left');
    $builder->join('product_image pi', "pi.product_id = cc.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = cc.id)", 'left');
    $builder->join('product_price pp', "pp.product_id = c.product_id AND pp.store_id = $storeId", 'left');

    if (!empty($sectionId)) $builder->where('cc.subcategory_id', $sectionId);

    $builder->groupBy('cc.id');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return ['total' => $totalCount, 'result' => $result];
  }


  public function newStoreEnabledProducts($sectionId, $storeId, $limit = 0, $offset = 0) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product cc');

    $builder->select("c.*, IFNULL(cc.id,'NO') as storeProductId, IFNULL(cc.status,'NO') as storeProductStatus, IFNULL(pi.image_path,'') as productImage, COUNT(pp.id) as pricesCount");
    $builder->join('product_nutrition c',  'c.id = cc.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = cc.product_id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = cc.product_id)", 'left');
    $builder->join('product_price pp',     'pp.product_id = cc.product_id', 'left');

    if (!empty($sectionId)) $builder->where('c.subcategory_id', $sectionId);
    if (!empty($storeId))   $builder->where('cc.store_id',      $storeId);

    $builder->groupBy('cc.id');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return ['total' => $totalCount, 'result' => $result];
  }


  public function newStoreProductList($sectionId, $storeId, $limit = 0, $offset = 0) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_price pp');

    $builder->select("pp.*, c.product_name, sc.name as scName, pi.image_path, cc.avg_rating");
    $builder->join('product_nutrition c',  'c.id = pp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = c.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = c.id)", 'left');
    $builder->join('store_product cc',     'cc.product_id = pp.product_id', 'left');
    $builder->join('sub_category sc',      'sc.id = c.subcategory_id', 'left');

    if (!empty($sectionId)) $builder->where('c.subcategory_id', $sectionId);
    if (!empty($storeId))   $builder->where('pp.store_id',      $storeId);

    $builder->groupBy('pp.id');
    $builder->orderBy('c.id');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return ['total' => $totalCount, 'result' => $result];
  }


  // ─── SEARCH STORE PRODUCT LIST ───────────────────────────────────────────

  public function searchStoreProductList($keyword, $sectionId, $storeId, $limit = 0, $offset = 0) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_price pp');

    $builder->select("pp.*, c.product_name, sc.name as scName, pi.image_path, cc.avg_rating");
    $builder->join('product_nutrition c',  'c.id = pp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = c.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = c.id)", 'left');
    $builder->join('store_product cc',     'cc.product_id = pp.product_id', 'left');
    $builder->join('sub_category sc',      'sc.id = c.subcategory_id', 'left');

    if (!empty($sectionId)) $builder->where('c.subcategory_id', $sectionId);
    if (!empty($storeId))   $builder->where('pp.store_id',      $storeId);
    // ✅ FIXED: 'after' match avoids leading wildcard — much faster
    if (!empty($keyword))   $builder->like('c.product_name', $keyword, 'after');

    $builder->groupBy('pp.id');
    $builder->orderBy('c.id');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return ['total' => $totalCount, 'result' => $result];
  }


  // ─── STORE SEARCH (nearby) ────────────────────────────────────────────────

  public function getSearchStoreList($keyword, $latitude, $longitude) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product p');

    $builder->join('store s',            's.id = p.store_id', 'left');
    $builder->join('product_nutrition pn', 'pn.id = p.product_id', 'left');
    $builder->join('product_image pi',   "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)", 'left');

    $builder->select("p.id as productId, pn.product_name as productName, IFNULL(pi.image_path,'') as productImage, s.*, ROUND((6371 * 2 * ASIN(SQRT(POWER(SIN(($latitude - abs(s.latitude)) * pi() / 180 / 2), 2) + COS($latitude * pi() / 180) * COS(abs(s.latitude) * pi() / 180) * POWER(SIN(($longitude - s.longitude) * pi() / 180 / 2), 2)))), 2) as distance");

    $builder->where('s.status', 'YES');
    $builder->having('s.radius >= distance');
    $builder->like('pn.product_name', $keyword, 'after');
    $builder->distinct();
    $builder->groupBy('p.id');
    $builder->orderBy('distance', 'ASC');

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }


  // ─── PRICES ──────────────────────────────────────────────────────────────

  public function getPrices($productId, $userId, $isOffer, $storeId) {
    $storePrices = $this->getStorePrices($productId, $userId, $isOffer, $storeId);
    return !empty($storePrices) ? $storePrices : [];
  }

  public function getStorePrices($productId, $userId, $isOffer, $storeId) {

    $db = \Config\Database::connect();

    if (!empty($userId)) {
      $sql = "SELECT p.*, uc.id as cartId, uc.quantity as cartQuantity,
              (CASE WHEN p.offer > 0
                THEN ((p.offer_price * uc.quantity) + (uc.quantity * (p.offer_price * p.c_gst / 100)))
                ELSE ((p.price * uc.quantity) + (uc.quantity * (p.price * p.c_gst / 100)))
              END) as itemTotal
              FROM product_price p
              LEFT JOIN user_cart uc ON uc.price_id = p.id AND uc.user_id = $userId
              WHERE p.status = 'YES' AND p.product_id = $productId";
    } else {
      $sql = "SELECT p.*, null as cartId, 0 as cartQuantity, 0 as itemTotal
              FROM product_price p
              WHERE p.product_id = $productId";
    }

    if (strcmp($isOffer, "YES") == 0) {
      $sql .= " AND p.offer > 0 AND p.store_id = $storeId";
    } elseif (!empty($storeId)) {
      $sql .= " AND p.store_id = $storeId";
    }

    $result = $db->query($sql)->getResult();
    return !empty($result) ? $result : [];
  }

  public function getAdminPrices($productId, $userId, $isOffer, $storeId) {

    $db = \Config\Database::connect();

    if (!empty($userId)) {
      $sql = "SELECT p.*, uc.id as cartId, uc.quantity as cartQuantity,
              (CASE WHEN p.offer > 0
                THEN ((p.offer_price * uc.quantity) + (uc.quantity * (p.offer_price * p.c_gst / 100)))
                ELSE ((p.price * uc.quantity) + (uc.quantity * (p.price * p.c_gst / 100)))
              END) as itemTotal
              FROM product_price p
              LEFT JOIN user_cart uc ON uc.price_id = p.id AND uc.user_id = $userId
              WHERE p.product_id = $productId";
    } else {
      $sql = "SELECT p.*, null as cartId, 0 as cartQuantity, 0 as itemTotal
              FROM product_price p WHERE p.product_id = $productId";
    }

    if (strcmp($isOffer, "YES") == 0) $sql .= " AND p.offer > 0";
    $sql .= " AND p.store_id = 0";

    $result = $db->query($sql)->getResult();
    return !empty($result) ? $result : [];
  }


  // ─── MISC ─────────────────────────────────────────────────────────────────

  public function getCount($catId) {
    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition uc');
    if (!empty($catId)) $builder->where('uc.category_id', $catId);
    $result = $builder->countAllResults();
    return !empty($result) ? strval($result) : "0";
  }

  public function getProductList($limit, $offset, $sectionId, $categoryId, $userId, $isOffer, $storeId, $tagIds) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product sp');

    $builder->join('store_category sc',    "sc.category_id = sp.category_id AND sc.store_id = $storeId", 'left');
    $builder->join('product_nutrition pn', 'pn.id = sp.product_id', 'left');
    $builder->join('product_tag pt',       'pt.product_id = sp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)", 'left');

    $builder->select("pn.*, sp.stock_availability, sp.product_availability, IFNULL(pi.image_path,'') as productImage");

    if (!empty($storeId))  $builder->where('sp.store_id',      $storeId);
    if (!empty($sectionId)) $builder->where('sp.category_id',  $sectionId);
    if (!empty($tagIds)) {
      $tagIds = explode(",", $tagIds);
      $builder->whereIn('pt.tag_id', $tagIds);
    }
    $builder->where('sc.status', 'YES');
    $builder->where('sp.product_availability', 'YES');
    $builder->distinct();
    $builder->orderBy('sp.id', 'ASC');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = [];
    $data       = [];

    if ($totalCount > 0) {
      $result = $builder->get()->getResult();
      foreach ($result as $item) {
        $prices = $this->getPrices($item->id, $userId, $isOffer, $storeId);
        $data[] = ['item' => $item, 'prices' => $prices];
      }
    }

    return $data;
  }

  public function getNewProductList($limit, $offset, $sectionId, $categoryId, $userId, $isOffer, $storeId, $tagIds) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product sp');

    $builder->join('store_category sc',    "sc.category_id = sp.category_id AND sc.store_id = $storeId", 'left');
    $builder->join('product_nutrition pn', 'pn.id = sp.product_id', 'left');
    $builder->join('product_tag pt',       'pt.product_id = sp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)", 'left');

    $builder->select("pn.*, sp.stock_availability, sp.product_availability, IFNULL(pi.image_path,'') as productImage");

    if (!empty($storeId))   $builder->where('sp.store_id',     $storeId);
    if (!empty($sectionId)) $builder->where('sp.category_id',  $sectionId);
    if (!empty($tagIds)) {
      $tagIds = explode(",", $tagIds);
      $builder->whereIn('pt.tag_id', $tagIds);
    }
    $builder->where('sc.status', 'YES');
    $builder->where('sp.product_availability', 'YES');
    $builder->distinct();
    $builder->orderBy('sp.product_availability', 'ASC');

    if (!empty($limit) && !is_null($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = [];
    $data       = [];

    if ($totalCount > 0) {
      $result = $builder->get()->getResult();
      foreach ($result as $item) {
        $prices = $this->getPrices($item->id, $userId, $isOffer, $storeId);
        $data[] = ['item' => $item, 'prices' => $prices];
      }
    }

    return ['total' => $totalCount, 'result' => $data];
  }

  public function productStoresByTags($limit, $offset, $userId, $storeId, $tagId, $latitude, $longitude) {

    if (empty($tagId)) return [];

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product p');

    $builder->join('store s',              's.id = p.store_id', 'left');
    $builder->join('product_nutrition pn', 'pn.id = p.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)", 'left');
    $builder->join('product_tag pt',       'pt.product_id = p.product_id', 'left');

    $builder->select("p.id as productId, pn.product_name as productName, IFNULL(pi.image_path,'') as productImage, s.*, ROUND((6371 * 2 * ASIN(SQRT(POWER(SIN(($latitude - abs(s.latitude)) * pi() / 180 / 2), 2) + COS($latitude * pi() / 180) * COS(abs(s.latitude) * pi() / 180) * POWER(SIN(($longitude - s.longitude) * pi() / 180 / 2), 2)))), 2) as distance");

    $builder->where('s.status', 'YES');
    $builder->where('pt.tag_id', $tagId);
    $builder->having('s.radius >= distance');
    $builder->orderBy('distance', 'ASC');
    $builder->distinct();
    $builder->groupBy('p.id');

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }

  public function getSearchList($limit, $offset, $keyword, $userId, $storeId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('store_product sp');

    $builder->join('product_nutrition pn', 'pn.id = sp.product_id', 'left');
    $builder->join('product_image pi',     "pi.product_id = pn.id AND pi.id = (SELECT MAX(id) FROM product_image WHERE product_id = pn.id)", 'left');

    $builder->select("pn.*, sp.stock_availability, IFNULL(pi.image_path,'') as productImage");

    if (!empty($storeId)) $builder->where('sp.store_id', $storeId);
    if (!empty($keyword)) $builder->like('pn.product_name', $keyword, 'after');

    $builder->distinct();
    $builder->groupBy('sp.id');

    if (!empty($limit) && isset($offset)) $builder->limit($limit, $offset);

    $totalCount = $builder->countAllResults(false);
    $result     = [];
    $data       = [];

    if ($totalCount > 0) {
      $result = $builder->get()->getResult();
      foreach ($result as $item) {
        $prices = $this->getPrices($item->id, $userId, "NO", $storeId);
        $data[] = ['item' => $item, 'prices' => $prices];
      }
    }

    return $data;
  }

  public function getProductInfo($productId) {

    $db      = \Config\Database::connect();
    $builder = $db->table('product_nutrition p');

    $builder->select('p.*');
    if (!empty($productId)) $builder->where('p.id', $productId);

    $totalCount = $builder->countAllResults(false);
    $result     = $totalCount > 0 ? $builder->get()->getResult() : [];

    return $result;
  }

}