<?php

namespace TCG\Voyager\Tests\Unit\Actions;

use TCG\Voyager\Actions\AbstractAction;
use TCG\Voyager\Facades\Voyager;
use TCG\Voyager\Models\User;
use TCG\Voyager\Tests\TestCase;

/**
 * Concrete action filling the interface methods, base of the mocked and anonymous test actions.
 */
class ConcreteAction extends AbstractAction
{
    public function getTitle()
    {
        return 'title';
    }

    public function getIcon()
    {
        return 'icon';
    }

    public function getPolicy()
    {
        return 'read';
    }

    public function getDefaultRoute()
    {
        return null;
    }
}

class AbstractActionTest extends TestCase
{
    /**
     * The users DataType instance.
     *
     * @var \TCG\Voyager\Models\DataType
     */
    protected $userDataType;

    /**
     * A dummy user instance.
     *
     * @var \TCG\Voyager\Models\User
     */
    protected $user;

    public function setUp(): void
    {
        parent::setUp();

        $role = \TCG\Voyager\Models\Role::create(['name' => 'test_role', 'display_name' => 'Test Role']);
        $this->userDataType = Voyager::model('DataType')->where('name', 'users')->first();
        $this->user = \TCG\Voyager\Models\User::factory()->create();
    }

    /**
     * This test checks that `getRoute` method calls the `getDefaultRoute`
     * method if the given key is empty.
     */
    public function testGetRouteWithEmptyKey()
    {
        $stub = $this->getMockBuilder(ConcreteAction::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getDefaultRoute'])
            ->getMock();

        // The `getDefaultRoute` method is called as default inside the
        // `getRoute` method to retrieve the route.
        $stub->expects($this->any())
             ->method('getDefaultRoute')
             ->willReturn(true);

        $this->assertTrue($stub->getRoute($this->userDataType->name));
    }

    /**
     * This test checks that `getRoute` method calls the expected method when a
     * key is given.
     */
    public function testGetRouteWithCustomKey()
    {
        $stub = new class($this->userDataType, $this->user) extends ConcreteAction {
            public function getCustomRoute()
            {
                return true;
            }
        };

        // The key that's passed to the `getRoute` method will be capitalized
        // and putted between 'get' and 'Route'. Calling `getRoute('custom')`
        // will call the `getCustomRoute` method if it's defined.
        $this->assertTrue($stub->getRoute('custom'));
    }

    /**
     * This test checks that `getAttributes` method will give us the expected
     * output.
     */
    public function testConvertAttributesToHtml()
    {
        $stub = $this->getMockBuilder(ConcreteAction::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getAttributes'])
            ->getMock();

        $stub->expects($this->any())
             ->method('getAttributes')
             ->willReturn([
                 'class'   => 'class1 class2',
                 'data-id' => 5,
                 'id'      => 'delete-5',
             ]);

        $this->assertEquals('class="class1 class2" data-id="5" id="delete-5"', $stub->convertAttributesToHtml());
    }

    /**
     * This test checks that `shouldActionDisplayOnDataType` method returns true
     * if the action should be displayed for every data type.
     */
    public function testShouldActionDisplayOnDataTypeWithDefaultDataType()
    {
        $action = new ConcreteAction($this->userDataType, $this->user);

        $this->assertTrue($action->shouldActionDisplayOnDataType());
    }

    /**
     * This test checks that `shouldActionDisplayOnDataType` method returns true
     * if the action should only be displayed for a specific data type.
     */
    public function testTrueIsReturnedIfDataTypeMatchesTheOneWhereTheActionWasCreatedFor()
    {
        $stub = $this->getMockBuilder(ConcreteAction::class)
            ->setConstructorArgs([$this->userDataType, $this->user])
            ->onlyMethods(['getDataType'])
            ->getMock();

        $stub->expects($this->any())
             ->method('getDataType')
             ->willReturn($this->userDataType->name);

        $this->assertTrue($stub->shouldActionDisplayOnDataType());
    }

    /**
     * This test checks that `shouldActionDisplayOnDataType` method returns false
     * if the action should only be displayed for a specific data type.
     */
    public function testFalseIsReturnedIfDataTypeDoesNotMatchesTheOneWhereTheActionWasCreatedFor()
    {
        $stub = $this->getMockBuilder(ConcreteAction::class)
            ->setConstructorArgs([$this->userDataType, $this->user])
            ->onlyMethods(['getDataType'])
            ->getMock();

        $stub->expects($this->any())
             ->method('getDataType')
             ->willReturn('not users'); // different data type

        $this->assertFalse($stub->shouldActionDisplayOnDataType());
    }
}
