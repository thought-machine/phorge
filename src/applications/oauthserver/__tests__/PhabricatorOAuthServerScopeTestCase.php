<?php

final class PhabricatorOAuthServerScopeTestCase
  extends PhutilTestCase {

  public function testFilterScope() {
    $read = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ;
    $write = PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_WRITE;

    $requested = array_fuse(array($read, $write, 'whoami', 'offline_access'));
    $this->assertEqual(
      array_fuse(array($read, $write)),
      PhabricatorOAuthServerScope::filterScope($requested));
  }

  public function testEveryScopeIsDescribed() {
    foreach (PhabricatorOAuthServerScope::getScopeMap() as $key => $spec) {
      $this->assertTrue(
        phutil_nonempty_string(idx($spec, 'name')),
        pht('Scope "%s" has a name.', $key));
      $this->assertTrue(
        phutil_nonempty_string(idx($spec, 'description')),
        pht('Scope "%s" has a description.', $key));
    }
  }

  public function testMethodScopeMapIsValid() {
    $scopes = PhabricatorOAuthServerScope::getScopeMap();
    $methods = ConduitAPIMethod::loadAllConduitMethods();

    foreach (PhabricatorOAuthServerScope::getMethodScopeMap()
      as $method_name => $scope) {
      $this->assertTrue(
        isset($methods[$method_name]),
        pht('Scoped method "%s" exists.', $method_name));
      $this->assertTrue(
        isset($scopes[$scope]),
        pht('Method "%s" maps to a known scope.', $method_name));
      $this->assertEqual(
        $scope,
        $methods[$method_name]->getRequiredScope(),
        pht('Method "%s" reports its scope.', $method_name));
    }
  }

  public function testUnlistedMethodsAreNeverAllowed() {
    $never = ConduitAPIMethod::SCOPE_NEVER;
    $unlisted = array(
      'conduit.connect',
      'differential.creatediff',
      'differential.createrevision',
      'differential.setdiffproperty',
      'harbormaster.sendmessage',
      'maniphest.edit',
      'maniphest.search',
      'user.search',
    );

    $methods = ConduitAPIMethod::loadAllConduitMethods();
    foreach ($unlisted as $method_name) {
      $this->assertEqual(
        $never,
        $methods[$method_name]->getRequiredScope(),
        pht('Method "%s" is unavailable to OAuth.', $method_name));
    }
  }

  public function testTransactionSearchIsRestrictedToRevisions() {
    $drev = 'PHID-DREV-abcdefghijklmnopqrst';
    $task = 'PHID-TASK-abcdefghijklmnopqrst';

    $allowed = array(
      array('objectIdentifier' => 'D123'),
      array('objectIdentifier' => $drev),
      array('objectType' => 'DREV'),
      array('objectType' => 'DREV', 'objectIdentifier' => 'D1'),
    );

    $denied = array(
      array(),
      array('objectIdentifier' => 'T123'),
      array('objectIdentifier' => $task),
      array('objectIdentifier' => 'D0'),
      array('objectIdentifier' => 'D12x'),
      array('objectIdentifier' => "D12\n"),
      array('objectIdentifier' => ''),
      array('objectIdentifier' => 123),
      array('objectIdentifier' => array('D1')),
      array('objectType' => 'TASK'),
      array('objectType' => array('DREV')),
      array('objectType' => 'TASK', 'objectIdentifier' => 'D1'),
      array('objectType' => 'DREV', 'objectIdentifier' => 'T1'),
    );

    $this->assertScopes(
      new TransactionSearchConduitAPIMethod(),
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ,
      $allowed,
      $denied);
  }

  public function testRevisionEditCanNotCreateRevisions() {
    $allowed = array(
      array('objectIdentifier' => 'D123'),
      array('objectIdentifier' => 123),
      array('objectIdentifier' => 'PHID-DREV-abcdefghijklmnopqrst'),
    );

    $denied = array(
      array(),
      array('objectIdentifier' => ''),
      array('objectIdentifier' => 0),
      array('objectIdentifier' => null),
      array('objectIdentifier' => array('D1')),
      array('objectIdentifier' => true),
    );

    $this->assertScopes(
      new DifferentialRevisionEditConduitAPIMethod(),
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_WRITE,
      $allowed,
      $denied);
  }

  public function testOtherMethodsAreUnaffectedByParameters() {
    $method = new DifferentialRevisionSearchConduitAPIMethod();
    $this->assertEqual(
      PhabricatorOAuthServerScope::SCOPE_DIFFERENTIAL_READ,
      $this->getScopeForRequest($method, array()));

    $method = new UserWhoAmIConduitAPIMethod();
    $this->assertEqual(
      ConduitAPIMethod::SCOPE_ALWAYS,
      $this->getScopeForRequest($method, array()));
  }

  private function assertScopes(
    ConduitAPIMethod $method,
    $scope,
    array $allowed,
    array $denied) {

    $method_name = $method->getAPIMethodName();

    foreach ($allowed as $params) {
      $this->assertEqual(
        $scope,
        $this->getScopeForRequest($method, $params),
        pht('"%s" is allowed with %s', $method_name, json_encode($params)));
    }

    foreach ($denied as $params) {
      $this->assertEqual(
        ConduitAPIMethod::SCOPE_NEVER,
        $this->getScopeForRequest($method, $params),
        pht('"%s" is denied with %s', $method_name, json_encode($params)));
    }
  }

  private function getScopeForRequest(
    ConduitAPIMethod $method,
    array $params) {

    $request = new ConduitAPIRequest($params, false);
    return PhabricatorOAuthServerScope::getRequiredScopeForRequest(
      $method,
      $request);
  }

}
