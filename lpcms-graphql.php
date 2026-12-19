<?php
// Read-only, bounded GraphQL JSON-document resolvers for the split storage model.
if (!defined('CMS_VERSION')) { http_response_code(404); exit; }

function cms_graphql_lang(array $data,array $args): ?string {
  if (!array_key_exists('lang',$args) || $args['lang']===null || $args['lang']==='') return null;
  if (!is_string($args['lang']) || !in_array(strtolower($args['lang']),cms_language_codes($data),true)) throw new InvalidArgumentException('Unsupported language.');
  return strtolower($args['lang']);
}
function cms_graphql_localize($value,array $data,?string $lang) {
  if ($lang===null || !is_array($value)) return $value;
  if (cms_storage_is_list($value)) return array_map(fn($item)=>cms_graphql_localize($item,$data,$lang),$value);
  $textFields=['title','name','label','text','body','content','subtitle','preheader','excerpt','description','question','answer','alt','caption','buttonText','features','html','summary','metaDescription'];
  foreach ($value as $key=>$entry) {
    if ($key==='i18n') continue; // Keep stored translation dictionaries available.
    if (in_array($key,$textFields,true)) $entry=cms_localized_value($data,$value,$key,$lang,$entry);
    $value[$key]=cms_graphql_localize($entry,$data,$lang);
  }
  return $value;
}
function cms_graphql_filter_array(array $data,string $path,array $args): array {
  $limit=max(1,min(100,(int)($args['limit']??20)));$offset=max(0,min(10000,(int)($args['offset']??0)));
  $category=is_scalar($args['category']??null)?substr((string)$args['category'],0,200):'';
  $search=is_scalar($args['search']??null)?cms_hybrid_fold(substr((string)$args['search'],0,200)):'';
  $slug=is_scalar($args['slug']??null)?substr((string)$args['slug'],0,200):'';
  $items=cms_storage_path_get($data,$path,$found);
  if(!is_array($items))$items=[];
  $filtered=array_values(array_filter($items,fn($row)=>cms_hybrid_matches($row,$category,$search,$slug)));
  return ['items'=>array_slice($filtered,$offset,$limit),'total'=>count($filtered),'limit'=>$limit,'offset'=>$offset,'hasMore'=>$offset+$limit<count($filtered)];
}
function cms_graphql_selection_checked(string $query,array $variables): array {
  if(strlen($query)>16384)throw new InvalidArgumentException('GraphQL query is too large.');
  $tokens=cms_graphql_tokens($query);
  if(!$tokens || count($tokens)>3000)throw new InvalidArgumentException('Empty or excessively complex GraphQL query.');
  if(in_array($tokens[0],['mutation','subscription'],true))throw new InvalidArgumentException('Only read-only GraphQL queries are supported.');
  $depth=0;
  foreach($tokens as $token){
    if($token==='{'){if(++$depth>12)throw new InvalidArgumentException('GraphQL selection exceeds depth 12.');}
    elseif($token==='}'&&--$depth<0)throw new InvalidArgumentException('Malformed GraphQL selection.');
  }
  if($depth!==0)throw new InvalidArgumentException('Malformed GraphQL selection.');
  // Bound nested variable/list arguments as well as field nesting.
  $nest=0;
  foreach($tokens as $token){
    if($token==='['||$token==='('){if(++$nest>12)throw new InvalidArgumentException('GraphQL arguments are too deeply nested.');}
    elseif($token===']'||$token===')'){$nest--;}
  }
  $i=0;cms_graphql_skip_definition($tokens,$i);$selection=cms_graphql_parse_selection($tokens,$i,$variables);
  if(!$selection||count($selection)>30||$i!==count($tokens))throw new InvalidArgumentException('Invalid GraphQL selection; up to 30 root fields are supported.');
  return $selection;
}
function cms_graphql_storage_execute(array $static, string $mode,array $selection): array {
  $full=$mode==='hybrid'?null:$static;$out=[];$cache=[];
  foreach($selection as $field){
    $name=$field['name'];$args=$field['args'];$lang=cms_graphql_lang($static,$args);
    $group=in_array($name,['products','productList'],true)?'products':(in_array($name,['blog','postList'],true)?'blog':'');
    $bounded=in_array($name,['productList','postList'],true)||($group!==''&&(isset($args['limit'])||isset($args['offset'])||isset($args['category'])||isset($args['search'])));
    if($bounded){
      $path=$group.'.items';$sig=cms_storage_encode([$path,$args]);
      if(!array_key_exists($sig,$cache)){
        if($mode==='hybrid')$cache[$sig]=cms_hybrid_query($static,$path,$args);
        else {
          if($mode==='sqlite'&&$full===null)$full=cms_storage_merge_defaults(cms_default_data(),cms_storage_read_unlocked());
          $cache[$sig]=cms_graphql_filter_array($full??$static,$path,$args);
        }
      }
      $page=$cache[$sig];
      if($name==='productList'||$name==='postList')$value=$page;
      else { $value=$static[$group]??[];$value['items']=$page['items'];$value['total']=$page['total'];$value['limit']=$page['limit'];$value['offset']=$page['offset'];$value['hasMore']=$page['hasMore']; }
    } elseif($name==='page'||$name==='pages'){
      $value=cms_graphql_root_value($mode==='sqlite'?($full??($full=cms_storage_merge_defaults(cms_default_data(),cms_storage_read_unlocked()))):$static,$name,$args);
    } elseif($mode==='hybrid'&&in_array($name,['post','product'],true)&&is_string($args['slug']??null)&&$args['slug']!=='') {
      $path=$name==='post'?'blog.items':'products.items';
      $match=cms_hybrid_query($static,$path,['slug'=>$args['slug'],'limit'=>1]);
      $value=$match['items'][0]??null;
      // Retain legacy slug normalization/title-derived routing semantics.
      if($value===null){if($full===null)$full=cms_storage_merge_defaults(cms_default_data(),cms_storage_read_unlocked());$value=cms_graphql_root_value($full,$name,$args);}
    } else {
      if($full===null)$full=cms_storage_merge_defaults(cms_default_data(),cms_storage_read_unlocked());
      $value=cms_graphql_root_value($full,$name,$args);
    }
    $value=cms_graphql_localize($value,$static,$lang);
    $out[$field['alias']]=cms_graphql_project($value,$field['children']);
  }
  return ['data'=>$out];
}
function cms_graphql_handle_storage_request(): void {
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  if(!in_array($method,['GET','POST','OPTIONS'],true))cms_json(['errors'=>[['message'=>'Method not allowed.']]],405);
  try {
    if(!is_file(DATA_FILE)&&cms_storage_mode()!=='sqlite')cms_storage_load();
    $payload=$method==='POST'?json_decode(file_get_contents('php://input',false,null,0,65537)?:'',true):$_GET;
    if($method!=='OPTIONS'&&!is_array($payload))throw new InvalidArgumentException('Invalid GraphQL JSON payload.');
    $query=is_string($payload['query']??null)?$payload['query']:'';
    $vars=$payload['variables']??[];
    if(is_string($vars))$vars=json_decode($vars,true);
    if(!is_array($vars))$vars=[];
    $response=cms_storage_locked(function()use($query,$vars,$method){
      $mode=cms_storage_mode();
      // Read the JSON document, never reconstruct the whole SQLite store for
      // bounded catalogue/post list and page requests.
      $static=$mode==='sqlite'?cms_storage_merge_defaults(cms_default_data(),cms_storage_read_unlocked()):cms_storage_merge_defaults(cms_default_data(),cms_hybrid_read_raw());
      if($mode==='json'&&isset($static['_lpcms_hybrid']))throw new RuntimeException('Hybrid database is unavailable.');
      $settings=cms_headless_settings($static);
      if(empty($settings['enabled'])||empty($settings['graphqlEnabled']))return [$static,['errors'=>[['message'=>'GraphQL API is disabled.']]],404];
      if($method==='OPTIONS')return [$static,[],204];
      try{$selection=cms_graphql_selection_checked($query,$vars);$result=cms_graphql_storage_execute($static,$mode,$selection);return [$static,$result,200];}
      catch(InvalidArgumentException $e){return [$static,['errors'=>[['message'=>$e->getMessage()]]],400];}
    },false);
    [$static,$result,$status]=$response;
    cms_apply_headless_cors($static);
    if($method==='POST')header('Cache-Control: no-store');
    if($status===204){http_response_code(204);exit;}
    cms_json($result,$status);
  }catch(InvalidArgumentException $e){cms_json(['errors'=>[['message'=>$e->getMessage()]]],400);}
  catch(Throwable $e){error_log('LPCMS GraphQL: '.$e->getMessage());cms_json(['errors'=>[['message'=>'GraphQL storage unavailable.']]],503);}
}
