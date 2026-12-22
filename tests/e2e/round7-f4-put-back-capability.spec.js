const { test, expect, wp } = require( './utils' );

const LOGIN = 'rrsputback';

const cleanUp = () => {
	for ( const args of [ [ 'user', 'delete', LOGIN, '--yes' ], [ 'option', 'delete', 'role_right_sizer_alerts' ], [ 'option', 'delete', 'role_right_sizer_changes' ] ] ) {
		try {
			wp( ...args );
		} catch ( error ) {
			// Not there.
		}
	}
};

test.describe( 'Role Right-Sizer: put back a capability', () => {
	test.beforeEach( cleanUp );
	test.afterAll( cleanUp );

	test( 'a capability given outside the plugin is listed and can be taken away again, and Undo gives it back', () => {
		wp( 'user', 'create', LOGIN, `${ LOGIN }@example.com`, '--role=subscriber', '--user_pass=password' );
		wp( 'user', 'add-cap', LOGIN, 'upload_files' );

		const alert = JSON.parse( wp( 'role-right-sizer', 'alerts', 'list', '--format=json' ) ).find( ( row ) => row.what.includes( 'upload_files' ) );
		expect( alert ).toBeTruthy();

		wp( 'role-right-sizer', 'alerts', 'put-back', alert.id, '--yes' );
		expect( wp( 'user', 'list-caps', LOGIN ) ).not.toContain( 'upload_files' );
		expect( JSON.parse( wp( 'role-right-sizer', 'alerts', 'list', '--format=json' ) ).find( ( row ) => row.id === alert.id ) ).toBeUndefined();

		const change = JSON.parse( wp( 'role-right-sizer', 'changes', '--format=json' ) ).find( ( row ) => row.kind === 'revoke_cap' );
		expect( change ).toMatchObject( { after: '-upload_files' } );

		wp( 'role-right-sizer', 'undo', String( change.id ) );
		expect( wp( 'user', 'list-caps', LOGIN ) ).toContain( 'upload_files' );
	} );
} );
